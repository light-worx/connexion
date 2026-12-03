package main

import (
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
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

type Slide struct {
	ID     string    `json:"id"`
	Kind   string    `json:"kind"` // text | title | media
	Flow   string    `json:"flow,omitempty"`
	Label  string    `json:"label"`
	Ref    string    `json:"ref,omitempty"`
	Lines  []string  `json:"lines"`
	Verses []Verse   `json:"verses,omitempty"`
	Media  *MediaRef `json:"media,omitempty"`
}

type Item struct {
	ID       int             `json:"id"`
	Type     string          `json:"type"`
	Title    string          `json:"title"`
	Subtitle *string         `json:"subtitle"`
	Source   json.RawMessage `json:"source"`
	Slides   []Slide         `json:"slides"`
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

// MediaState is the operator's video transport. Restart is a counter: every
// change tells the output to jump back to the start.
type MediaState struct {
	Playing bool `json:"playing"`
	Restart int  `json:"restart"`
}

type State struct {
	Bundle   *Bundle    `json:"bundle"`
	Media    MediaState `json:"media"`
	Item     int        `json:"item"`
	Slide    int        `json:"slide"`
	Mode     string     `json:"mode"` // live | blank | logo
	Rev      int        `json:"rev"`
	Source   string     `json:"source"` // cloud | cache
	SyncedAt string     `json:"synced_at"`
}

type Hub struct {
	mu    sync.Mutex
	state State
	subs  map[chan []byte]struct{}
}

func NewHub() *Hub {
	return &Hub{
		state: State{Mode: "blank", Media: MediaState{Playing: true}},
		subs:  map[chan []byte]struct{}{},
	}
}

// SetBundle installs a bundle. If it is the same service as before (a
// re-sync), the operator's position and mode are kept; otherwise the output
// starts blank at the first slide so nothing appears unexpectedly.
func (h *Hub) SetBundle(b *Bundle, source string) {
	h.mu.Lock()
	defer h.mu.Unlock()

	same := h.state.Bundle != nil && h.state.Bundle.Service.ID == b.Service.ID
	h.state.Bundle = b
	h.state.Source = source
	h.state.SyncedAt = time.Now().Format(time.RFC3339)

	if same {
		h.clamp()
	} else {
		h.state.Item, h.state.Slide, h.state.Mode = 0, 0, "blank"
		h.state.Media.Playing = true
	}
	h.state.Rev++
	h.broadcastLocked()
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

func (h *Hub) Control(action string, item, slide int) error {
	h.mu.Lock()
	defer h.mu.Unlock()

	b := h.state.Bundle
	if b == nil || len(b.Items) == 0 {
		return errors.New("no service loaded")
	}

	switch action {
	case "next":
		h.step(1)
	case "prev":
		h.step(-1)
	case "nextitem":
		if h.state.Item+1 < len(b.Items) {
			h.state.Item++
			h.state.Slide = 0
		}
		h.state.Mode = "live"
		h.state.Media.Playing = true
	case "previtem":
		if h.state.Item > 0 {
			h.state.Item--
			h.state.Slide = 0
		}
		h.state.Mode = "live"
		h.state.Media.Playing = true
	case "goto":
		if item < 0 || item >= len(b.Items) || slide < 0 || slide >= len(b.Items[item].Slides) {
			return errors.New("slide out of range")
		}
		h.state.Item, h.state.Slide, h.state.Mode = item, slide, "live"
		h.state.Media.Playing = true
	case "blank", "logo", "live":
		h.state.Mode = action
	case "play":
		h.state.Media.Playing = true
	case "pause":
		h.state.Media.Playing = false
	case "restart":
		h.state.Media.Restart++
		h.state.Media.Playing = true
	default:
		return fmt.Errorf("unknown action %q", action)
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
	h.state.Item, h.state.Slide, h.state.Mode = i, s, "live"
	h.state.Media.Playing = true // a new slide's video starts playing
}

func (h *Hub) Snapshot() []byte {
	h.mu.Lock()
	defer h.mu.Unlock()
	msg, _ := json.Marshal(h.state)
	return msg
}

func (h *Hub) broadcastLocked() {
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
