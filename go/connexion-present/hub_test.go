package main

import (
	"testing"
	"time"
)

func slides(n int) []Slide {
	s := make([]Slide, n)
	for i := range s {
		s[i] = Slide{ID: string(rune('a' + i)), Kind: "text", Lines: []string{"x"}}
	}
	return s
}

func testBundle(slideshow *SlideshowCfg) *Bundle {
	return &Bundle{Version: 1, Hash: "h", Service: ServiceInfo{ID: 1}, Items: []Item{
		{ID: 1, Type: "song", Title: "Song", Slides: slides(3)},
		{ID: 2, Type: "mediagroup", Title: "Adverts", Slideshow: slideshow, Slides: slides(3)},
		{ID: 3, Type: "song", Title: "Last", Slides: slides(2)},
	}}
}

func get(h *Hub) State {
	h.mu.Lock()
	defer h.mu.Unlock()
	return h.state
}

func must(t *testing.T, err error) {
	t.Helper()
	if err != nil {
		t.Fatal(err)
	}
}

func TestNavigationRespectsBlank(t *testing.T) {
	h := newHub(time.Second, time.Hour)
	h.SetBundle(testBundle(nil), "cloud")
	if get(h).Mode != "blank" {
		t.Fatal("a freshly loaded service must start blank")
	}

	must(t, h.Control("goto", 2, 1))
	must(t, h.Control("next", 0, 0))
	must(t, h.Control("prev", 0, 0))
	must(t, h.Control("nextitem", 0, 0))
	must(t, h.Control("previtem", 0, 0))
	if s := get(h); s.Mode != "blank" {
		t.Fatalf("navigating must not unblank the output, mode = %s", s.Mode)
	}

	must(t, h.Control("live", 0, 0))
	must(t, h.Control("next", 0, 0))
	must(t, h.Control("goto", 0, 0))
	if get(h).Mode != "live" {
		t.Fatal("navigating must not blank an output that is showing")
	}
	must(t, h.Control("blank", 0, 0))
	if get(h).Mode != "blank" {
		t.Fatal("blank should blank")
	}
}

func TestGotoSetsPosition(t *testing.T) {
	h := newHub(time.Second, time.Hour)
	h.SetBundle(testBundle(nil), "cloud")
	must(t, h.Control("goto", 2, 1))
	if s := get(h); s.Item != 2 || s.Slide != 1 {
		t.Fatalf("got item %d slide %d", s.Item, s.Slide)
	}
	if err := h.Control("goto", 9, 0); err == nil {
		t.Fatal("out of range goto should fail")
	}
	if err := h.Control("logo", 0, 0); err == nil {
		t.Fatal("logo mode was removed")
	}
}

func waitFor(t *testing.T, what string, cond func() bool) {
	t.Helper()
	for i := 0; i < 200; i++ {
		if cond() {
			return
		}
		time.Sleep(5 * time.Millisecond)
	}
	t.Fatalf("timed out waiting for: %s", what)
}

func TestSlideshowAdvancesAndLoops(t *testing.T) {
	h := newHub(20*time.Millisecond, 2*time.Millisecond) // "1 second" = 20ms
	h.SetBundle(testBundle(&SlideshowCfg{Interval: 2, Loop: true}), "cloud")
	must(t, h.Control("goto", 1, 0))
	if !get(h).Slideshow.Running {
		t.Fatal("entering an image group should start its slideshow")
	}

	time.Sleep(120 * time.Millisecond)
	if get(h).Slide != 0 {
		t.Fatal("a blanked output must not advance (the first image gets its full time when shown)")
	}

	must(t, h.Control("live", 0, 0))
	seen := map[int]bool{}
	waitFor(t, "visit every slide and wrap back to the first", func() bool {
		s := get(h)
		seen[s.Slide] = true
		return len(seen) == 3 && s.Slide == 0 && seen[2]
	})
	if s := get(h); s.Item != 1 {
		t.Fatalf("a looping slideshow must stay on its own item, item = %d", s.Item)
	}
}

func TestSlideshowStopsAtEndWithoutLoop(t *testing.T) {
	h := newHub(20*time.Millisecond, 2*time.Millisecond)
	h.SetBundle(testBundle(&SlideshowCfg{Interval: 1, Loop: false}), "cloud")
	must(t, h.Control("goto", 1, 0))
	must(t, h.Control("live", 0, 0))
	waitFor(t, "stop on the last image", func() bool { s := get(h); return s.Slide == 2 && !s.Slideshow.Running })
	time.Sleep(100 * time.Millisecond)
	if get(h).Slide != 2 {
		t.Fatal("must stay on the last image")
	}
}

func TestSlideshowPauseResumeAndManualNavigation(t *testing.T) {
	h := newHub(30*time.Millisecond, 2*time.Millisecond)
	h.SetBundle(testBundle(&SlideshowCfg{Interval: 2, Loop: true}), "cloud")
	must(t, h.Control("goto", 1, 0))
	must(t, h.Control("live", 0, 0))
	must(t, h.Control("slideshow_pause", 0, 0))
	pos := get(h).Slide
	time.Sleep(200 * time.Millisecond)
	if get(h).Slide != pos {
		t.Fatal("paused slideshow must not advance")
	}
	must(t, h.Control("slideshow_play", 0, 0))
	waitFor(t, "advance after resuming", func() bool { return get(h).Slide != pos })

	// a manual click restarts the timer, so it does not advance right after
	must(t, h.Control("goto", 1, 2))
	time.Sleep(25 * time.Millisecond) // less than the 60ms interval
	if get(h).Slide != 2 {
		t.Fatal("manual navigation should give the new slide a full interval")
	}

	// leaving the group stops the slideshow; other items never auto-advance
	must(t, h.Control("goto", 0, 0))
	if get(h).Slideshow.Running {
		t.Fatal("slideshow must stop when you leave the group")
	}
	time.Sleep(150 * time.Millisecond)
	if s := get(h); s.Item != 0 || s.Slide != 0 {
		t.Fatalf("ordinary items must not advance by themselves: %d/%d", s.Item, s.Slide)
	}
}

func TestSlideshowPlayIgnoredOutsideGroup(t *testing.T) {
	h := newHub(time.Second, time.Hour)
	h.SetBundle(testBundle(&SlideshowCfg{Interval: 2, Loop: true}), "cloud")
	must(t, h.Control("goto", 0, 0))
	must(t, h.Control("slideshow_play", 0, 0))
	if get(h).Slideshow.Running {
		t.Fatal("play on an ordinary item must not start a slideshow")
	}
}

func TestResyncKeepsPositionAndMode(t *testing.T) {
	h := newHub(time.Second, time.Hour)
	h.SetBundle(testBundle(nil), "cloud")
	must(t, h.Control("goto", 2, 1))
	must(t, h.Control("live", 0, 0))
	h.SetBundle(testBundle(nil), "cloud")
	if s := get(h); s.Item != 2 || s.Slide != 1 || s.Mode != "live" {
		t.Fatalf("re-sync of the same service lost the place: %+v", s)
	}
	other := testBundle(nil)
	other.Service.ID = 2
	h.SetBundle(other, "cloud")
	if s := get(h); s.Item != 0 || s.Mode != "blank" {
		t.Fatalf("a different service should start blank at the beginning: %+v", s)
	}
}

func TestAppearanceValidation(t *testing.T) {
	ok := defaultAppearance()
	if err := ok.validate(); err != nil {
		t.Fatal(err)
	}
	bad := []Appearance{
		{FontFamily: "", FontSize: 80, Background: "#000000", TextColor: "#ffffff"},
		{FontFamily: "Arial; color:red", FontSize: 80, Background: "#000000", TextColor: "#ffffff"},
		{FontFamily: `x"} body{display:none`, FontSize: 80, Background: "#000000", TextColor: "#ffffff"},
		{FontFamily: "Arial", FontSize: 5, Background: "#000000", TextColor: "#ffffff"},
		{FontFamily: "Arial", FontSize: 900, Background: "#000000", TextColor: "#ffffff"},
		{FontFamily: "Arial", FontSize: 80, Background: "red", TextColor: "#ffffff"},
		{FontFamily: "Arial", FontSize: 80, Background: "#000000", TextColor: "url(x)"},
	}
	for i, a := range bad {
		if a.validate() == nil {
			t.Errorf("case %d should be rejected: %+v", i, a)
		}
	}
	good := Appearance{FontFamily: "  Times New Roman ", FontSize: 64, Background: "#1A2B3C", TextColor: "#ffffff"}
	if err := good.validate(); err != nil || good.FontFamily != "Times New Roman" {
		t.Fatalf("valid appearance rejected or untrimmed: %v %q", err, good.FontFamily)
	}
}

func TestSetAppearanceBroadcasts(t *testing.T) {
	h := newHub(time.Second, time.Hour)
	ch := h.subscribe()
	a := defaultAppearance()
	a.FontSize = 55
	h.SetAppearance(a)
	select {
	case <-ch:
	case <-time.After(time.Second):
		t.Fatal("appearance change was not broadcast")
	}
	if h.Appearance().FontSize != 55 {
		t.Fatal("appearance not stored")
	}
}
