package main

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"fmt"
	"io"
	"mime"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"
)

var (
	hashRe = regexp.MustCompile(`^[a-f0-9]{64}$`)
	extRe  = regexp.MustCompile(`^[a-z0-9]{1,5}$`)
	nameRe = regexp.MustCompile(`^[a-f0-9]{64}\.[a-z0-9]{1,5}$`)
)

func init() {
	// Minimal systems (notably Windows) may not know these.
	for ext, typ := range map[string]string{
		".mp4": "video/mp4", ".m4v": "video/mp4", ".webm": "video/webm",
		".mov": "video/quicktime", ".ogv": "video/ogg", ".webp": "image/webp",
	} {
		mime.AddExtensionType(ext, typ)
	}
}

type MediaReport struct {
	Downloaded int
	Cached     int
	Failed     []string
}

func (a *App) mediaDir() string { return filepath.Join(a.cfg.DataDir, "media") }

func mediaName(m *MediaRef) string { return m.Hash + "." + m.Ext }

func validMedia(m *MediaRef) bool {
	return hashRe.MatchString(m.Hash) && extRe.MatchString(m.Ext) && strings.HasPrefix(m.Path, "/")
}

// uniqueMedia lists each distinct file in a bundle once.
func uniqueMedia(b *Bundle) []*MediaRef {
	seen := map[string]bool{}
	var out []*MediaRef
	for _, it := range b.Items {
		for i := range it.Slides {
			m := it.Slides[i].Media
			if m == nil || seen[m.Hash] {
				continue
			}
			seen[m.Hash] = true
			out = append(out, m)
		}
	}
	return out
}

// syncMedia downloads any media the bundle needs that isn't on disk yet.
func (a *App) syncMedia(b *Bundle) MediaReport {
	var rep MediaReport
	os.MkdirAll(a.mediaDir(), 0o755)
	for _, m := range uniqueMedia(b) {
		if !validMedia(m) {
			rep.Failed = append(rep.Failed, "a media file with invalid details")
			continue
		}
		if _, err := os.Stat(filepath.Join(a.mediaDir(), mediaName(m))); err == nil {
			rep.Cached++
			continue
		}
		if err := a.downloadMedia(m); err != nil {
			rep.Failed = append(rep.Failed, fmt.Sprintf("%s (%v)", mediaName(m)[:8], err))
			continue
		}
		rep.Downloaded++
	}
	return rep
}

// missingMedia counts files a (cached) bundle refers to that aren't on disk.
func (a *App) missingMedia(b *Bundle) int {
	n := 0
	for _, m := range uniqueMedia(b) {
		if !validMedia(m) {
			n++
			continue
		}
		if _, err := os.Stat(filepath.Join(a.mediaDir(), mediaName(m))); err != nil {
			n++
		}
	}
	return n
}

func (a *App) downloadMedia(m *MediaRef) error {
	ctx, cancel := context.WithTimeout(context.Background(), 45*time.Minute)
	defer cancel()

	req, _ := http.NewRequestWithContext(ctx, "GET", a.cfg.BaseURL+m.Path, nil)
	req.Header.Set("Authorization", "Bearer "+a.cfg.Token)

	resp, err := http.DefaultClient.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		return fmt.Errorf("HTTP %d", resp.StatusCode)
	}

	final := filepath.Join(a.mediaDir(), mediaName(m))
	tmp := final + ".part"
	f, err := os.Create(tmp)
	if err != nil {
		return err
	}
	h := sha256.New()
	_, err = io.Copy(io.MultiWriter(f, h), io.LimitReader(resp.Body, 4<<30))
	f.Close()
	if err != nil {
		os.Remove(tmp)
		return err
	}
	if hex.EncodeToString(h.Sum(nil)) != m.Hash {
		os.Remove(tmp)
		return fmt.Errorf("file arrived damaged")
	}
	return os.Rename(tmp, final) // only ever a complete, verified file
}

// handleMedia serves /media/<hash>.<ext>, with Range support for video seeking.
func (a *App) handleMedia(w http.ResponseWriter, r *http.Request) {
	name := r.PathValue("name")
	if !nameRe.MatchString(name) {
		http.NotFound(w, r)
		return
	}
	w.Header().Set("Cache-Control", "public, max-age=31536000, immutable") // content-addressed
	http.ServeFile(w, r, filepath.Join(a.mediaDir(), name))
}

// mediaNote turns a report into a short message for the operator.
func (r MediaReport) note() (string, bool) {
	if len(r.Failed) > 0 {
		return fmt.Sprintf("Synced, but %d media file(s) couldn't be downloaded and will not show: %s",
			len(r.Failed), strings.Join(r.Failed, "; ")), false
	}
	switch {
	case r.Downloaded > 0:
		return fmt.Sprintf("Synced. %d media file(s) downloaded.", r.Downloaded), true
	default:
		return "Synced", true
	}
}
