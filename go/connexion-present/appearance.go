package main

import (
	"encoding/json"
	"errors"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"
)

var (
	colourRe = regexp.MustCompile(`^#[0-9a-fA-F]{6}$`)
	fontRe   = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9 ._-]{0,59}$`)
)

// validate keeps every value safe to place into a page's styling.
func (a *Appearance) validate() error {
	a.FontFamily = strings.TrimSpace(a.FontFamily)
	if !fontRe.MatchString(a.FontFamily) {
		return errors.New("Font name can only use letters, numbers, spaces, dots and hyphens")
	}
	if a.FontSize < 20 || a.FontSize > 300 {
		return errors.New("Largest text size must be between 20 and 300")
	}
	if !colourRe.MatchString(a.Background) || !colourRe.MatchString(a.TextColor) {
		return errors.New("Colours must look like #RRGGBB")
	}
	return nil
}

func (a *App) appearancePath() string { return filepath.Join(a.cfg.DataDir, "appearance.json") }

func (a *App) loadAppearance() {
	raw, err := os.ReadFile(a.appearancePath())
	if err != nil {
		return
	}
	ap := defaultAppearance()
	if json.Unmarshal(raw, &ap) != nil || ap.validate() != nil {
		return // keep the defaults rather than a damaged file
	}
	a.hub.SetAppearance(ap)
}

func (a *App) saveAppearance(ap Appearance) {
	out, _ := json.MarshalIndent(ap, "", "  ")
	tmp := a.appearancePath() + ".tmp"
	if os.WriteFile(tmp, out, 0o644) == nil {
		os.Rename(tmp, a.appearancePath())
	}
}

func (a *App) handleAppearance(w http.ResponseWriter, r *http.Request) {
	var req struct {
		Reset bool `json:"reset"`
		Appearance
	}
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil {
		httpError(w, http.StatusBadRequest, "invalid request")
		return
	}
	ap := req.Appearance
	if req.Reset {
		ap = defaultAppearance()
	}
	if err := ap.validate(); err != nil {
		httpError(w, http.StatusBadRequest, err.Error())
		return
	}
	a.hub.SetAppearance(ap)
	a.saveAppearance(ap)
	writeJSON(w, map[string]any{"ok": true, "appearance": ap})
}
