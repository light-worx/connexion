package main

import (
	"embed"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"io/fs"
	"log"
	"net"
	"net/http"
	"os"
	"os/signal"
	"path/filepath"
	"sort"
	"strconv"
	"strings"
	"syscall"
	"time"
)

//go:embed web
var webFS embed.FS

type Config struct {
	BaseURL string `json:"base_url"`
	Token   string `json:"token"`
	Listen  string `json:"listen"`
	DataDir string `json:"data_dir"`

	// Optional. Full path to Chrome/Chromium/Edge if it isn't found automatically.
	Browser string `json:"browser,omitempty"`
	// Optional. Lets the control page add, move and remove items in the service. Must match
	// presentation_write_token in Connexion. Leave out to keep the app read-only.
	WriteToken string `json:"write_token,omitempty"`
	// Optional. Seconds between checks for changes to today's services (default 20; 0 = only at start and on "Sync now").
	AutoSyncSeconds *int `json:"auto_sync_seconds,omitempty"`
	// Optional. "x,y" of the projector screen if the control page can't work it out, e.g. "1920,0".
	ProjectorPosition string `json:"projector_position,omitempty"`
}

type App struct {
	cfg    Config
	hub    *Hub
	client *http.Client
	// Lists are small; a short timeout keeps the app responsive when offline.
	listClient *http.Client
	auto       autoSync
	proj       Projector
}

func main() {
	cfgPath := flag.String("config", "config.json", "path to the config file")
	flag.Parse()

	absCfg, err := filepath.Abs(*cfgPath)
	if err != nil {
		log.Fatal(err)
	}
	cfg, err := loadConfig(absCfg)
	if err != nil {
		log.Fatal(err)
	}
	if err := os.MkdirAll(filepath.Join(cfg.DataDir, "bundles"), 0o755); err != nil {
		log.Fatal(err)
	}

	app := &App{cfg: cfg, hub: NewHub(), client: &http.Client{Timeout: 20 * time.Second}, listClient: &http.Client{Timeout: 8 * time.Second}}
	app.loadAppearance()
	app.resumeLast()
	app.startAutoSync() // finds and loads today's service(s), then watches for edits

	// Ctrl+C or a service stop must not leave a kiosk window behind.
	sig := make(chan os.Signal, 1)
	signal.Notify(sig, os.Interrupt, syscall.SIGTERM)
	go func() {
		<-sig
		app.stopProjector()
		os.Exit(0)
	}()

	mux := http.NewServeMux()
	mux.HandleFunc("GET /{$}", app.page("web/control.html"))
	mux.HandleFunc("GET /output", app.page("web/output.html"))
	mux.HandleFunc("GET /stage", app.page("web/stage.html"))
	mux.HandleFunc("GET /api/edit/search", app.handleEditSearch)
	mux.HandleFunc("GET /api/edit/bible", app.handleEditBible)
	mux.HandleFunc("POST /api/edit/add", app.handleEditAdd)
	mux.HandleFunc("POST /api/edit/move", app.handleEditMove)
	mux.HandleFunc("POST /api/edit/remove", app.handleEditRemove)
	mux.HandleFunc("GET /media/{name}", app.handleMedia)
	mux.HandleFunc("GET /api/events", app.hub.serveEvents)
	mux.HandleFunc("GET /api/state", app.handleState)
	mux.HandleFunc("GET /api/cached", app.handleCached)
	mux.HandleFunc("POST /api/sync", app.handleSync)
	mux.HandleFunc("POST /api/load", app.handleLoad)
	mux.HandleFunc("POST /api/open", app.handleOpen)
	mux.HandleFunc("POST /api/refresh", app.handleRefresh)
	mux.HandleFunc("GET /api/services", app.handleServices)
	mux.HandleFunc("POST /api/control", app.handleControl)
	mux.HandleFunc("POST /api/quit", app.handleQuit)
	mux.HandleFunc("POST /api/video-ended", app.handleVideoEnded)
	mux.HandleFunc("POST /api/appearance", app.handleAppearance)
	mux.HandleFunc("GET /api/projector", app.handleProjector)
	mux.HandleFunc("POST /api/projector", app.handleProjector)

	ln, err := net.Listen("tcp", cfg.Listen)
	if err != nil {
		log.Fatalf("Can't listen on %s: %v\n"+
			"Another copy of Connexion Present may still be running (try: pkill -f connexion-present),\n"+
			"or change \"listen\" in %s to another port.", cfg.Listen, err, absCfg)
	}

	host := cfg.Listen
	if strings.HasPrefix(host, ":") {
		host = "localhost" + host
	}
	fmt.Println("Connexion Present is running")
	fmt.Println("  Config:   " + absCfg)
	fmt.Println("  Data:     " + cfg.DataDir)
	fmt.Printf("  Connexion: %s (token set: %v)\n", cfg.BaseURL, cfg.Token != "")
	fmt.Println("  Control:  http://" + host + "/")
	fmt.Println("  Output:   http://" + host + "/output")
	fmt.Println("  OBS:      http://" + host + "/output?mode=transparent")
	if strings.HasPrefix(cfg.Listen, "127.") || strings.HasPrefix(cfg.Listen, "localhost") {
		fmt.Println("  (this PC only; set \"listen\": \":8080\" in config.json to allow phones)")
	}

	log.Fatal(http.Serve(ln, mux))
}

func loadConfig(path string) (Config, error) {
	cfg := Config{Listen: "127.0.0.1:8080", DataDir: "data"}
	raw, err := os.ReadFile(path)
	if errors.Is(err, os.ErrNotExist) {
		tmpl := Config{BaseURL: "https://your-connexion-site.example", Token: "", Listen: cfg.Listen, DataDir: cfg.DataDir}
		out, _ := json.MarshalIndent(tmpl, "", "  ")
		if werr := os.WriteFile(path, out, 0o600); werr != nil {
			return cfg, werr
		}
		return cfg, fmt.Errorf("created %s: set base_url and token (from Connexion's presentation_token setting), then start again", path)
	}
	if err != nil {
		return cfg, err
	}
	if err := json.Unmarshal(raw, &cfg); err != nil {
		return cfg, fmt.Errorf("%s: %w", path, err)
	}
	cfg.BaseURL = strings.TrimRight(cfg.BaseURL, "/")
	if !filepath.IsAbs(cfg.DataDir) {
		cfg.DataDir = filepath.Join(filepath.Dir(path), cfg.DataDir)
	}
	return cfg, nil
}

// ── Pages ───────────────────────────────────────────────────────────────────

func (a *App) page(name string) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		b, err := fs.ReadFile(webFS, name)
		if err != nil {
			http.NotFound(w, r)
			return
		}
		w.Header().Set("Content-Type", "text/html; charset=utf-8")
		w.Header().Set("Cache-Control", "no-store")
		w.Write(b)
	}
}

// ── API ─────────────────────────────────────────────────────────────────────

func (a *App) handleState(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Content-Type", "application/json")
	w.Write(a.hub.Snapshot())
}

func (a *App) handleSync(w http.ResponseWriter, r *http.Request) {
	id, ok := readServiceID(w, r)
	if !ok {
		return
	}
	a.auto.syncMu.Lock()
	defer a.auto.syncMu.Unlock()
	a.noteManual()
	b, raw, err := a.fetchBundle(id)
	if err != nil {
		httpError(w, http.StatusBadGateway, err.Error())
		return
	}
	if err := a.saveBundle(id, raw); err != nil {
		log.Printf("could not cache service %d: %v", id, err)
	}
	rep := a.syncMedia(b) // fetch media before the bundle goes live
	a.hub.SetBundle(b, "cloud")
	a.saveLast(id)
	note, good := rep.note()
	writeJSON(w, map[string]any{"ok": true, "note": note, "warn": !good})
}

func (a *App) handleLoad(w http.ResponseWriter, r *http.Request) {
	id, ok := readServiceID(w, r)
	if !ok {
		return
	}
	a.noteManual()
	b, err := a.loadBundle(id)
	if err != nil {
		httpError(w, http.StatusNotFound, "That service isn't cached on this computer yet")
		return
	}
	a.hub.SetBundle(b, "cache")
	a.saveLast(id)
	note, warn := "Loaded the saved copy", false
	if n := a.missingMedia(b); n > 0 {
		note, warn = fmt.Sprintf("Loaded the saved copy, but %d media file(s) aren't on this computer. Sync while online to fetch them", n), true
	}
	writeJSON(w, map[string]any{"ok": true, "note": note, "warn": warn})
}

func (a *App) handleControl(w http.ResponseWriter, r *http.Request) {
	var req struct {
		Action string `json:"action"`
		Item   int    `json:"item"`
		Slide  int    `json:"slide"`
	}
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil {
		httpError(w, http.StatusBadRequest, "invalid request")
		return
	}
	if err := a.hub.Control(req.Action, req.Item, req.Slide); err != nil {
		httpError(w, http.StatusBadRequest, err.Error())
		return
	}
	writeJSON(w, map[string]any{"ok": true})
}

// handleQuit stops the program, so a kiosk-mode browser (no window buttons)
// can still close it. Only the computer running the app may do this, and the
// JSON content type means a web page on another site can't trigger it.
func (a *App) handleQuit(w http.ResponseWriter, r *http.Request) {
	if !requireLocal(w, r, true) {
		return
	}
	writeJSON(w, map[string]any{"ok": true})
	go func() {
		time.Sleep(300 * time.Millisecond) // let the reply reach the browser
		a.stopProjector()
		log.Println("Closed from the control page")
		os.Exit(0)
	}()
}

// handleVideoEnded is how a clip in an image group moves its slideshow on.
// The projector window is the authority; the control page's small preview only
// counts when no projector window is open (e.g. rehearsing on one screen).
func (a *App) handleVideoEnded(w http.ResponseWriter, r *http.Request) {
	if !strings.HasPrefix(r.Header.Get("Content-Type"), "application/json") {
		httpError(w, http.StatusBadRequest, "invalid request")
		return
	}
	var req struct {
		Item  int    `json:"item"`
		Slide int    `json:"slide"`
		From  string `json:"from"`
	}
	if err := decodeJSON(r, &req); err != nil {
		httpError(w, http.StatusBadRequest, "invalid request")
		return
	}
	if req.From == "preview" && a.projectorRunning() {
		writeJSON(w, map[string]any{"ok": true})
		return
	}
	a.hub.VideoEnded(req.Item, req.Slide)
	writeJSON(w, map[string]any{"ok": true})
}

func (a *App) handleCached(w http.ResponseWriter, r *http.Request) {
	type entry struct {
		ID    int    `json:"id"`
		Date  string `json:"date"`
		Time  string `json:"time"`
		Items int    `json:"items"`
	}
	list := []entry{}
	files, _ := filepath.Glob(filepath.Join(a.cfg.DataDir, "bundles", "service-*.json"))
	for _, f := range files {
		raw, err := os.ReadFile(f)
		if err != nil {
			continue
		}
		var b Bundle
		if json.Unmarshal(raw, &b) != nil {
			continue
		}
		list = append(list, entry{b.Service.ID, b.Service.Date, b.Service.Time, len(b.Items)})
	}
	sort.Slice(list, func(i, j int) bool {
		if list[i].Date != list[j].Date {
			return list[i].Date > list[j].Date
		}
		return list[i].Time < list[j].Time
	})
	writeJSON(w, list)
}

// ── Connexion sync and local cache ──────────────────────────────────────────

var errOffline = errors.New("Couldn't reach Connexion. Check the internet connection")

// apiGet asks Connexion for something, with the token, and explains failures in plain words.
func (a *App) apiGet(path string, client *http.Client) ([]byte, error) {
	if strings.Contains(a.cfg.BaseURL, "your-connexion-site") || a.cfg.BaseURL == "" {
		return nil, errors.New("base_url in the config file still isn't set. Edit it and restart")
	}
	if a.cfg.Token == "" {
		return nil, errors.New("token in the config file is empty. Edit it and restart")
	}
	req, _ := http.NewRequest("GET", a.cfg.BaseURL+path, nil)
	req.Header.Set("Authorization", "Bearer "+a.cfg.Token)
	req.Header.Set("Accept", "application/json")

	resp, err := client.Do(req)
	if err != nil {
		return nil, errOffline
	}
	defer resp.Body.Close()

	switch {
	case resp.StatusCode == http.StatusUnauthorized:
		return nil, errors.New("Connexion rejected the token. Check presentation_token in settings and config.json")
	case resp.StatusCode == http.StatusNotFound:
		return nil, errors.New("Not found, or the presentation module is switched off in Connexion")
	case resp.StatusCode != http.StatusOK:
		return nil, fmt.Errorf("Connexion returned an error (HTTP %d)", resp.StatusCode)
	}

	raw := make([]byte, 0, 64*1024)
	buf := make([]byte, 32*1024)
	for {
		n, rerr := resp.Body.Read(buf)
		raw = append(raw, buf[:n]...)
		if len(raw) > 20<<20 {
			return nil, errors.New("Connexion's response is unexpectedly large")
		}
		if rerr != nil {
			break
		}
	}
	return raw, nil
}

func (a *App) fetchBundle(id int) (*Bundle, []byte, error) {
	raw, err := a.apiGet(fmt.Sprintf("/api/presentation/services/%d/bundle", id), a.client)
	if err != nil {
		return nil, nil, err
	}
	var b Bundle
	if err := json.Unmarshal(raw, &b); err != nil {
		return nil, nil, errors.New("Connexion sent a response this app can't read")
	}
	if b.Version != 1 {
		return nil, nil, fmt.Errorf("Bundle version %d isn't supported by this app. Update Connexion Present", b.Version)
	}
	return &b, raw, nil
}

func (a *App) bundlePath(id int) string {
	return filepath.Join(a.cfg.DataDir, "bundles", "service-"+strconv.Itoa(id)+".json")
}

func (a *App) saveBundle(id int, raw []byte) error {
	tmp := a.bundlePath(id) + ".tmp"
	if err := os.WriteFile(tmp, raw, 0o644); err != nil {
		return err
	}
	return os.Rename(tmp, a.bundlePath(id)) // atomic: never leaves a half-written cache
}

func (a *App) loadBundle(id int) (*Bundle, error) {
	raw, err := os.ReadFile(a.bundlePath(id))
	if err != nil {
		return nil, err
	}
	var b Bundle
	if err := json.Unmarshal(raw, &b); err != nil {
		return nil, err
	}
	return &b, nil
}

func (a *App) lastPath() string { return filepath.Join(a.cfg.DataDir, "last.txt") }

func (a *App) saveLast(id int) {
	os.WriteFile(a.lastPath(), []byte(strconv.Itoa(id)), 0o644)
}

// resumeLast reloads the previous service from disk so a restart mid-week
// (or with no internet) still has something ready.
func (a *App) resumeLast() {
	raw, err := os.ReadFile(a.lastPath())
	if err != nil {
		return
	}
	id, err := strconv.Atoi(strings.TrimSpace(string(raw)))
	if err != nil {
		return
	}
	if b, err := a.loadBundle(id); err == nil {
		a.hub.SetBundle(b, "cache")
		log.Printf("resumed service %d from cache", id)
	}
}

// ── helpers ─────────────────────────────────────────────────────────────────

func decodeJSON(r *http.Request, v any) error {
	return json.NewDecoder(r.Body).Decode(v)
}

func readServiceID(w http.ResponseWriter, r *http.Request) (int, bool) {
	var req struct {
		ServiceID int `json:"service_id"`
	}
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil || req.ServiceID <= 0 {
		httpError(w, http.StatusBadRequest, "Enter a service ID")
		return 0, false
	}
	return req.ServiceID, true
}

func writeJSON(w http.ResponseWriter, v any) {
	w.Header().Set("Content-Type", "application/json")
	json.NewEncoder(w).Encode(v)
}

func httpError(w http.ResponseWriter, code int, msg string) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(code)
	json.NewEncoder(w).Encode(map[string]any{"ok": false, "error": msg})
}
