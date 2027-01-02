package main

import (
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"reflect"
	"sync"
	"time"
)

// ── Bundle: the contract with Connexion (SlideBuilder output) ───────────────

type Verse struct {
	N       int    `json:"n"`
	Chapter int    `json:"chapter,omitempty"`
	Text    string `json:"text"`
}

// MediaRef describes an image or video. Hash is a SHA-256; the local copy is
// stored as <hash>.<ext> and served at /media/<hash>.<ext>.
type MediaRef struct {
	ID   int    `json:"id"`
	Type string `json:"type"` // image | video
	Mime string `json:"mime"`
	Ext  string `json:"ext"`
	Hash string `json:"hash"`
	Size int64  `json:"size"`
	Path string `json:"path"`
	Loop bool   `json:"loop"`
}

type Run struct {
	Text string `json:"text"`
	Bold bool   `json:"bold,omitempty"`
}

type Slide struct {
	ID           string    `json:"id"`
	Kind         string    `json:"kind"` // text | title | media
	Flow         string    `json:"flow,omitempty"`
	Label        string    `json:"label"`
	Ref          string    `json:"ref,omitempty"`
	Lines        []string  `json:"lines"`
	Verses       []Verse   `json:"verses,omitempty"`
	Media        *MediaRef `json:"media,omitempty"`
	Runs         [][]Run   `json:"runs,omitempty"`
	Translations []string  `json:"translations,omitempty"`
}

// SlideshowCfg marks an item (an image group) whose slides advance by themselves.
type SlideshowCfg struct {
	Interval int  `json:"interval"` // seconds per slide
	Loop     bool `json:"loop"`
}

type Item struct {
	ID        int             `json:"id"`
	Type      string          `json:"type"`
	Title     string          `json:"title"`
	Subtitle  *string         `json:"subtitle"`
	Source    json.RawMessage `json:"source"`
	Slideshow *SlideshowCfg   `json:"slideshow,omitempty"`
	Slides    []Slide         `json:"slides"`
}

type ServiceInfo struct {
	ID      int     `json:"id"`
	Date    string  `json:"date"`
	Time    string  `json:"time"`
	Series  *string `json:"series"`
	Reading *string `json:"reading"`
}

type Bundle struct {
	Version     int         `json:"version"`
	GeneratedAt string      `json:"generated_at"`
	Hash        string      `json:"hash"`
	Service     ServiceInfo `json:"service"`
	Items       []Item      `json:"items"`
}

// ── Live state shared with every connected screen ───────────────────────────

// Appearance is the look of text slides. FontSize is the largest size text may
// be, in pixels on a 1080-high screen; the output shrinks text below it to fit.
type Appearance struct {
	FontFamily string `json:"font_family"`
	FontSize   int    `json:"font_size"`
	Background string `json:"background"`
	TextColor  string `json:"text_color"`
}

func defaultAppearance() Appearance {
	return Appearance{FontFamily: "Segoe UI", FontSize: 80, Background: "#000000", TextColor: "#ffffff"}
}

// MediaState is the operator's video transport. Restart is a counter: every
// change tells the output to jump back to the start.
type MediaState struct {
	Playing bool `json:"playing"`
	Restart int  `json:"restart"`
	// Started is false while a clip is waiting for the operator: the screen stays
	// blank until they start it. Once started it stays visible, even when paused.
	Started bool `json:"started"`
}

type SlideshowState struct {
	Running        bool  `json:"running"`
	TimerActive    bool  `json:"timer_active"`
	TimerStartedAt int64 `json:"timer_started_at,omitempty"` // Unix milliseconds
	TimerDuration  int64 `json:"timer_duration,omitempty"`   // milliseconds
}

type State struct {
	Bundle     *Bundle        `json:"bundle"`
	Item       int            `json:"item"`
	Slide      int            `json:"slide"`
	Mode       string         `json:"mode"` // live (showing) | blank
	Media      MediaState     `json:"media"`
	Slideshow  SlideshowState `json:"slideshow"`
	Appearance Appearance     `json:"appearance"`
	Rev        int            `json:"rev"`
	Source     string         `json:"source"` // cloud | cache
	SyncedAt   string         `json:"synced_at"`
	Sync       SyncState      `json:"sync"`
}

type Hub struct {
	mu         sync.Mutex
	state      State
	subs       map[chan []byte]struct{}
	slideStart time.Time     // when the current slide appeared (for slideshows)
	unit       time.Duration // one "second" of slideshow interval (shortened in tests)
}

func NewHub() *Hub { return newHub(time.Second, 250*time.Millisecond) }

func newHub(unit, tick time.Duration) *Hub {
	h := &Hub{
		state: State{Mode: "blank", Media: MediaState{}, Appearance: defaultAppearance(), Sync: SyncState{Today: []ListedService{}}},
		subs:  map[chan []byte]struct{}{},
		unit:  unit,
	}
	go h.runSlideshows(tick)
	return h
}

// SetBundle installs a bundle. If it is the same service as before (a
// re-sync), the operator's position and mode are kept; otherwise the output
// starts blank at the first slide so nothing appears unexpectedly.
func (h *Hub) SetBundle(b *Bundle, source string) {
	h.mu.Lock()
	defer h.mu.Unlock()

	old := h.state.Bundle
	same := old != nil && old.Service.ID == b.Service.ID

	// Where the operator is, by identity, so edits made above or below don't move them.
	curItem, curSlide := -1, ""
	if same && h.state.Item < len(old.Items) {
		oi := old.Items[h.state.Item]
		curItem = oi.ID
		if h.state.Slide < len(oi.Slides) {
			curSlide = oi.Slides[h.state.Slide].ID
		}
	}
	h.state.Bundle = b
	h.state.Source = source
	h.state.SyncedAt = time.Now().Format(time.RFC3339)

	if same {
		for i, it := range b.Items {
			if it.ID != curItem {
				continue
			}
			h.state.Item = i
			for n, sl := range it.Slides {
				if curSlide != "" && sl.ID == curSlide {
					h.state.Slide = n
					break
				}
			}
			break
		}
		h.clamp()
		h.state.Slideshow.Running = h.state.Slideshow.Running && h.hasSlideshow()
	} else {
		h.state.Item, h.state.Slide, h.state.Mode = 0, 0, "blank"
		h.armMediaLocked()
		h.state.Slideshow.Running = h.hasSlideshow()
		h.slideStart = time.Now()
	}
	h.state.Rev++
	h.broadcastLocked()
}

// armMediaLocked prepares the video controls for the slide just arrived at. A clip
// waits, paused behind a blank screen, until the operator starts it, so it never
// surprises anyone. Clips inside a slideshow are part of the show and start by themselves.
func (h *Hub) armMediaLocked() {
	auto := h.hasSlideshow()
	h.state.Media.Playing, h.state.Media.Started = auto, auto
}

// CurrentServiceID is the service on screen, or 0 if none.
func (h *Hub) CurrentServiceID() int {
	h.mu.Lock()
	defer h.mu.Unlock()
	if h.state.Bundle == nil {
		return 0
	}
	return h.state.Bundle.Service.ID
}

// ConfirmCloud marks the loaded copy as current when Connexion reports the same
// version, so a copy resumed from disk at start stops saying "saved copy".
func (h *Hub) ConfirmCloud(id int, hash string) {
	h.mu.Lock()
	defer h.mu.Unlock()
	b := h.state.Bundle
	if b == nil || b.Service.ID != id || b.Hash != hash || h.state.Source == "cloud" {
		return
	}
	h.state.Source = "cloud"
	h.state.SyncedAt = time.Now().Format(time.RFC3339)
	h.state.Rev++
	h.broadcastLocked()
}

// SetSync publishes the connection status; screens are only told if it changed.
func (h *Hub) SetSync(s SyncState) {
	h.mu.Lock()
	defer h.mu.Unlock()
	if reflect.DeepEqual(h.state.Sync, s) {
		return
	}
	h.state.Sync = s
	h.state.Rev++
	h.broadcastLocked()
}

func (h *Hub) SetAppearance(a Appearance) {
	h.mu.Lock()
	defer h.mu.Unlock()
	h.state.Appearance = a
	h.state.Rev++
	h.broadcastLocked()
}

func (h *Hub) Appearance() Appearance {
	h.mu.Lock()
	defer h.mu.Unlock()
	return h.state.Appearance
}

func (h *Hub) clamp() {
	b := h.state.Bundle
	if len(b.Items) == 0 {
		h.state.Item, h.state.Slide = 0, 0
		return
	}
	if h.state.Item >= len(b.Items) {
		h.state.Item = len(b.Items) - 1
	}
	if n := len(b.Items[h.state.Item].Slides); h.state.Slide >= n {
		h.state.Slide = max(n-1, 0)
	}
}

// hasSlideshow reports whether the current item is an auto-advancing image group.
func (h *Hub) hasSlideshow() bool {
	b := h.state.Bundle
	return b != nil && h.state.Item < len(b.Items) && b.Items[h.state.Item].Slideshow != nil
}

// Control applies an operator action. Moving between slides never changes
// whether the output is showing or blanked; only show/blank do that.
func (h *Hub) Control(action string, item, slide int) error {
	h.mu.Lock()
	defer h.mu.Unlock()

	b := h.state.Bundle
	if b == nil || len(b.Items) == 0 {
		return errors.New("no service loaded")
	}

	prevItem := h.state.Item
	moved := false

	switch action {
	case "next":
		h.step(1)
		moved = true
	case "prev":
		h.step(-1)
		moved = true
	case "nextitem":
		if h.state.Item+1 < len(b.Items) {
			h.state.Item++
			h.state.Slide = 0
		}
		moved = true
	case "previtem":
		if h.state.Item > 0 {
			h.state.Item--
			h.state.Slide = 0
		}
		moved = true
	case "goto":
		if item < 0 || item >= len(b.Items) || slide < 0 || slide >= len(b.Items[item].Slides) {
			return errors.New("slide out of range")
		}
		h.state.Item, h.state.Slide = item, slide
		moved = true
	case "live":
		h.state.Mode = "live"
		h.slideStart = time.Now() // a slideshow starts from a full interval when shown
	case "blank":
		h.state.Mode = "blank"
	case "play":
		h.state.Media.Playing, h.state.Media.Started = true, true
	case "pause":
		h.state.Media.Playing = false
	case "restart":
		h.state.Media.Restart++
		h.state.Media.Playing, h.state.Media.Started = true, true
	case "slideshow_play":
		h.state.Slideshow.Running = h.hasSlideshow()
		h.slideStart = time.Now()
	case "slideshow_pause":
		h.state.Slideshow.Running = false
	default:
		return fmt.Errorf("unknown action %q", action)
	}

	if moved {
		h.armMediaLocked()
		h.slideStart = time.Now()
		if h.state.Item != prevItem {
			h.state.Slideshow.Running = h.hasSlideshow() // entering an image group starts its slideshow
		}
	}

	h.state.Rev++
	h.broadcastLocked()
	return nil
}

func (h *Hub) step(d int) {
	b := h.state.Bundle
	i, s := h.state.Item, h.state.Slide
	if d > 0 {
		if s+1 < len(b.Items[i].Slides) {
			s++
		} else if i+1 < len(b.Items) {
			i++
			s = 0
		}
	} else {
		if s > 0 {
			s--
		} else if i > 0 {
			i--
			s = max(len(b.Items[i].Slides)-1, 0)
		}
	}
	h.state.Item, h.state.Slide = i, s
}

// runSlideshows advances image groups on their timer. It only runs while the
// output is showing, so the first image gets its full time when you press Show.
func (h *Hub) runSlideshows(tick time.Duration) {
	t := time.NewTicker(tick)
	defer t.Stop()
	for now := range t.C {
		h.mu.Lock()
		if h.advanceLocked(now) {
			h.state.Rev++
			h.broadcastLocked()
		}
		h.mu.Unlock()
	}
}

// slideshowActive reports whether the output is showing a running image group.
func (h *Hub) slideshowActive() bool {
	return h.state.Mode == "live" && h.state.Slideshow.Running && h.hasSlideshow()
}

// waitsForVideo is true for a clip that ends its own slide: the slideshow moves
// on when the video finishes, not after a fixed time. A looping clip never
// finishes, so it is timed like an image.
func waitsForVideo(sl Slide) bool {
	return sl.Media != nil && sl.Media.Type == "video" && !sl.Media.Loop
}

func (h *Hub) advanceLocked(now time.Time) bool {
	if !h.slideshowActive() {
		return false
	}
	it := h.state.Bundle.Items[h.state.Item]
	if h.state.Slide >= len(it.Slides) {
		return false
	}
	if waitsForVideo(it.Slides[h.state.Slide]) {
		return false // the clip decides when to move on
	}
	interval := max(it.Slideshow.Interval, 1)
	if now.Sub(h.slideStart) < time.Duration(interval)*h.unit {
		return false
	}
	return h.stepSlideshowLocked(now)
}

// stepSlideshowLocked moves to the next slide of the current image group,
// wrapping or stopping at the end according to the group's setting.
func (h *Hub) stepSlideshowLocked(now time.Time) bool {
	it := h.state.Bundle.Items[h.state.Item]
	switch {
	case h.state.Slide+1 < len(it.Slides):
		h.state.Slide++
	case it.Slideshow.Loop:
		h.state.Slide = 0
	default:
		h.state.Slideshow.Running = false // reached the end; stay on the last slide
		return true
	}
	h.slideStart = now
	h.state.Media.Playing, h.state.Media.Started = true, true // a clip that comes up next starts by itself
	return true
}

// VideoEnded is called by the output when a clip finishes (or fails to load).
// It only matters if that clip is the current slide of a running slideshow;
// duplicate or late reports from other screens are ignored.
func (h *Hub) VideoEnded(item, slide int) {
	h.mu.Lock()
	defer h.mu.Unlock()
	if !h.slideshowActive() || h.state.Item != item || h.state.Slide != slide {
		return
	}
	it := h.state.Bundle.Items[item]
	if slide >= len(it.Slides) || !waitsForVideo(it.Slides[slide]) {
		return
	}
	if h.stepSlideshowLocked(time.Now()) {
		h.state.Rev++
		h.broadcastLocked()
	}
}

// updateTimerLocked publishes the timing for the operator's countdown ring.
// The timer is active only while a timed slideshow slide is actually showing.
func (h *Hub) updateTimerLocked() {
	ss := &h.state.Slideshow
	if !h.slideshowActive() {
		ss.TimerActive, ss.TimerStartedAt, ss.TimerDuration = false, 0, 0
		return
	}

	it := h.state.Bundle.Items[h.state.Item]
	if h.state.Slide >= len(it.Slides) || waitsForVideo(it.Slides[h.state.Slide]) {
		ss.TimerActive, ss.TimerStartedAt, ss.TimerDuration = false, 0, 0
		return
	}

	duration := (time.Duration(max(it.Slideshow.Interval, 1)) * h.unit).Milliseconds()
	if duration < 1 || h.slideStart.IsZero() {
		ss.TimerActive, ss.TimerStartedAt, ss.TimerDuration = false, 0, 0
		return
	}

	ss.TimerActive = true
	ss.TimerStartedAt = h.slideStart.UnixMilli()
	ss.TimerDuration = duration
}

func (h *Hub) Snapshot() []byte {
	h.mu.Lock()
	defer h.mu.Unlock()
	h.updateTimerLocked()
	msg, _ := json.Marshal(h.state)
	return msg
}

func (h *Hub) broadcastLocked() {
	h.updateTimerLocked()
	msg, _ := json.Marshal(h.state)
	for ch := range h.subs {
		select {
		case ch <- msg:
		default:
			// Slow client: drop its stale message and send the newest.
			select {
			case <-ch:
			default:
			}
			select {
			case ch <- msg:
			default:
			}
		}
	}
}

func (h *Hub) subscribe() chan []byte {
	h.mu.Lock()
	defer h.mu.Unlock()
	ch := make(chan []byte, 4)
	h.subs[ch] = struct{}{}
	return ch
}

func (h *Hub) unsubscribe(ch chan []byte) {
	h.mu.Lock()
	defer h.mu.Unlock()
	delete(h.subs, ch)
}

// serveEvents streams state to a browser over Server-Sent Events. Browsers
// (and OBS) reconnect automatically and receive the current state at once.
func (h *Hub) serveEvents(w http.ResponseWriter, r *http.Request) {
	fl, ok := w.(http.Flusher)
	if !ok {
		http.Error(w, "streaming unsupported", http.StatusInternalServerError)
		return
	}
	w.Header().Set("Content-Type", "text/event-stream")
	w.Header().Set("Cache-Control", "no-cache")
	w.Header().Set("Connection", "keep-alive")

	ch := h.subscribe()
	defer h.unsubscribe(ch)

	fmt.Fprintf(w, "data: %s\n\n", h.Snapshot())
	fl.Flush()

	tick := time.NewTicker(15 * time.Second)
	defer tick.Stop()
	for {
		select {
		case <-r.Context().Done():
			return
		case msg := <-ch:
			fmt.Fprintf(w, "data: %s\n\n", msg)
			fl.Flush()
		case <-tick.C:
			fmt.Fprint(w, ": ping\n\n")
			fl.Flush()
		}
	}
}
