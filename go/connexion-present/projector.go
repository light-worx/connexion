package main

import (
	"errors"
	"fmt"
	"net"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"runtime"
	"strings"
	"sync"
	"time"
)

// Projector tracks the full-screen browser window this program launches.
type Projector struct {
	mu  sync.Mutex
	cmd *exec.Cmd
}

func (a *App) projectorURL() string {
	_, port, err := net.SplitHostPort(a.cfg.Listen)
	if err != nil || port == "" {
		port = "8080"
	}
	return "http://localhost:" + port + "/output"
}

func (a *App) projectorRunning() bool {
	a.proj.mu.Lock()
	defer a.proj.mu.Unlock()
	return a.proj.cmd != nil
}

// stopProjector closes the projector window if this program opened one.
func (a *App) stopProjector() {
	a.proj.mu.Lock()
	cmd := a.proj.cmd
	a.proj.cmd = nil
	a.proj.mu.Unlock()
	if cmd != nil && cmd.Process != nil {
		cmd.Process.Kill()
	}
}

// openProjector starts a kiosk-mode (full screen, no bars, no prompts)
// browser pointed at the output page, on the screen containing (x, y).
func (a *App) openProjector(x, y *int) (string, error) {
	exe, err := findBrowser(a.cfg.Browser)
	if err != nil {
		return "", err
	}

	px, py, havePos, err := a.projectorPosition(x, y)
	if err != nil {
		return "", err
	}

	if a.projectorRunning() { // moving to another screen: close, then reopen
		a.stopProjector()
		time.Sleep(600 * time.Millisecond)
	}

	profile, _ := filepath.Abs(filepath.Join(a.cfg.DataDir, "projector-profile"))
	args := []string{
		"--user-data-dir=" + profile, // its own profile, so it never joins your normal browser
		"--kiosk",
		"--app=" + a.projectorURL(),
		"--no-first-run",
		"--no-default-browser-check",
		"--disable-infobars",
		"--noerrdialogs",
		"--disable-session-crashed-bubble",
		"--autoplay-policy=no-user-gesture-required", // video sound without a click
	}
	where := "the default screen"
	if havePos {
		args = append(args, fmt.Sprintf("--window-position=%d,%d", px, py))
		where = "the chosen screen"
	}

	cmd := exec.Command(exe, args...)
	if err := cmd.Start(); err != nil {
		return "", fmt.Errorf("couldn't start the browser: %v", err)
	}
	a.proj.mu.Lock()
	a.proj.cmd = cmd
	a.proj.mu.Unlock()

	go func() { // forget it if it is closed some other way (e.g. Alt+F4)
		cmd.Wait()
		a.proj.mu.Lock()
		if a.proj.cmd == cmd {
			a.proj.cmd = nil
		}
		a.proj.mu.Unlock()
	}()

	return "Projector window opened on " + where, nil
}

// projectorPosition picks the target point: the request's, else config.json's.
func (a *App) projectorPosition(x, y *int) (int, int, bool, error) {
	px, py := 0, 0
	switch {
	case x != nil && y != nil:
		px, py = *x, *y
	case strings.TrimSpace(a.cfg.ProjectorPosition) != "":
		if _, err := fmt.Sscanf(strings.ReplaceAll(a.cfg.ProjectorPosition, " ", ""), "%d,%d", &px, &py); err != nil {
			return 0, 0, false, errors.New(`"projector_position" in config.json should look like "1920,0"`)
		}
	default:
		return 0, 0, false, nil
	}
	if px < -30000 || px > 30000 || py < -30000 || py > 30000 {
		return 0, 0, false, errors.New("screen position out of range")
	}
	return px, py, true, nil
}

func findBrowser(configured string) (string, error) {
	if configured != "" {
		if _, err := os.Stat(configured); err != nil {
			return "", fmt.Errorf("the browser set in config.json (%s) wasn't found", configured)
		}
		return configured, nil
	}

	var candidates []string
	switch runtime.GOOS {
	case "windows":
		for _, env := range []string{"ProgramFiles", "ProgramFiles(x86)", "LocalAppData"} {
			if base := os.Getenv(env); base != "" {
				candidates = append(candidates,
					filepath.Join(base, `Google\Chrome\Application\chrome.exe`),
					filepath.Join(base, `Microsoft\Edge\Application\msedge.exe`))
			}
		}
	case "darwin":
		candidates = []string{
			"/Applications/Google Chrome.app/Contents/MacOS/Google Chrome",
			"/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge",
			"/Applications/Chromium.app/Contents/MacOS/Chromium",
		}
	default:
		for _, n := range []string{"google-chrome", "google-chrome-stable", "chromium", "chromium-browser", "microsoft-edge", "microsoft-edge-stable"} {
			if p, err := exec.LookPath(n); err == nil {
				return p, nil
			}
		}
	}
	for _, c := range candidates {
		if _, err := os.Stat(c); err == nil {
			return c, nil
		}
	}
	return "", errors.New(`couldn't find Chrome, Chromium or Edge. Set "browser" in config.json to its full path`)
}

// requireLocal allows only this computer, and only JSON requests (which a web
// page on another site can't send without our permission).
func requireLocal(w http.ResponseWriter, r *http.Request, needJSON bool) bool {
	host, _, _ := net.SplitHostPort(r.RemoteAddr)
	if ip := net.ParseIP(host); ip == nil || !ip.IsLoopback() {
		httpError(w, http.StatusForbidden, "Only the computer running Connexion Present can do that")
		return false
	}
	if needJSON && !strings.HasPrefix(r.Header.Get("Content-Type"), "application/json") {
		httpError(w, http.StatusBadRequest, "invalid request")
		return false
	}
	return true
}

func (a *App) handleProjector(w http.ResponseWriter, r *http.Request) {
	if !requireLocal(w, r, r.Method == http.MethodPost) {
		return
	}
	if r.Method == http.MethodGet {
		writeJSON(w, map[string]any{"ok": true, "running": a.projectorRunning()})
		return
	}

	var req struct {
		Action string `json:"action"`
		X      *int   `json:"x"`
		Y      *int   `json:"y"`
	}
	if err := decodeJSON(r, &req); err != nil {
		httpError(w, http.StatusBadRequest, "invalid request")
		return
	}
	switch req.Action {
	case "open":
		note, err := a.openProjector(req.X, req.Y)
		if err != nil {
			httpError(w, http.StatusBadGateway, err.Error())
			return
		}
		writeJSON(w, map[string]any{"ok": true, "running": true, "note": note})
	case "close":
		a.stopProjector()
		writeJSON(w, map[string]any{"ok": true, "running": false})
	default:
		httpError(w, http.StatusBadRequest, "unknown action")
	}
}
