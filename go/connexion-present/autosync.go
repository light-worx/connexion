package main

import (
	"encoding/json"
	"errors"
	"fmt"
	"log"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"sync"
	"time"
)

// Automatic loading: when the app starts it asks Connexion what is on today,
// downloads those services, and picks the right one. It then keeps checking,
// so edits made in Connexion on the day arrive on their own.

const (
	dateFmt          = "2006-01-02"
	serviceMinutes   = 90 // a service counts as "current" until this long after it starts
	upcomingDays     = 28
	defaultAutoCheck = 20 // seconds between checks
)

// ListedService is one entry in Connexion's list of services.
type ListedService struct {
	ID      int     `json:"id"`
	Date    string  `json:"date"`
	Time    string  `json:"time"`
	Series  *string `json:"series"`
	Reading *string `json:"reading"`
	Items   int     `json:"items"`
	Hash    string  `json:"hash,omitempty"`
	Cached  bool    `json:"cached,omitempty"`
}

// SyncState is what every screen is told about the connection to Connexion.
type SyncState struct {
	Online  bool            `json:"online"`
	Busy    bool            `json:"busy"`
	CanEdit bool            `json:"can_edit"`
	Problem string          `json:"problem,omitempty"`
	Today   []ListedService `json:"today"`
	Note    string          `json:"note,omitempty"`
	NoteAt  string          `json:"note_at,omitempty"`
	Warn    bool            `json:"warn,omitempty"`
}

type autoSync struct {
	syncMu     sync.Mutex // one network sync at a time
	mu         sync.Mutex // guards the fields below
	st         SyncState
	upcoming   []ListedService
	manualDay  string            // the day the operator chose a service by hand
	mediaTried map[int]time.Time // when missing media was last retried
}

type refreshResult struct {
	Note string
	Warn bool
}

func (a *App) startAutoSync() {
	secs := defaultAutoCheck
	if a.cfg.AutoSyncSeconds != nil {
		secs = *a.cfg.AutoSyncSeconds
	}
	a.setState(func(s *SyncState) { s.CanEdit = a.editEnabled() })
	go func() {
		a.refresh(false)
		if secs <= 0 {
			return // only at start and on "Sync now"
		}
		if secs < 5 {
			secs = 5
		}
		for range time.Tick(time.Duration(secs) * time.Second) {
			a.refresh(false)
		}
	}()
}

// noteManual records that the operator picked a service, so automatic
// selection leaves the screen alone for the rest of the day.
func (a *App) noteManual() {
	a.auto.mu.Lock()
	a.auto.manualDay = time.Now().Format(dateFmt)
	a.auto.mu.Unlock()
}

// refresh checks Connexion for today's services, downloads whatever is new or
// changed, swaps changes into the service on screen without moving the
// operator's place, and (if nobody has chosen) loads the right service.
func (a *App) refresh(manual bool) refreshResult {
	a.auto.syncMu.Lock()
	defer a.auto.syncMu.Unlock()

	now := time.Now()
	today := now.Format(dateFmt)

	list, err := a.fetchList(today, today, true)
	if err != nil {
		return a.refreshFailed(err, today, now)
	}
	sortServices(list)

	if up, uerr := a.fetchList(now.AddDate(0, 0, 1).Format(dateFmt), now.AddDate(0, 0, upcomingDays).Format(dateFmt), false); uerr == nil {
		sortServices(up)
		a.auto.mu.Lock()
		a.auto.upcoming = up
		a.auto.mu.Unlock()
	}

	var todo []ListedService
	for _, sv := range list {
		if a.needsFetch(sv) {
			todo = append(todo, sv)
		}
	}
	if len(todo) > 0 || manual {
		a.setState(func(s *SyncState) { s.Busy = true })
	}

	cur := a.hub.CurrentServiceID()
	updatedCur := false
	var problems []string
	for _, sv := range todo {
		b, raw, ferr := a.fetchBundle(sv.ID)
		if ferr != nil {
			problems = append(problems, ferr.Error())
			continue
		}
		if serr := a.saveBundle(sv.ID, raw); serr != nil {
			log.Printf("could not cache service %d: %v", sv.ID, serr)
		}
		if note, good := a.syncMedia(b).note(); !good {
			problems = append(problems, note)
		}
		if sv.ID == cur { // media is in place, so the change goes live in one step
			a.hub.SetBundle(b, "cloud")
			updatedCur = true
		}
	}
	for _, sv := range list {
		if sv.ID == cur && sv.Hash != "" {
			a.hub.ConfirmCloud(sv.ID, sv.Hash) // the saved copy loaded at start is still current
		}
	}

	picked := a.autoPick(list, today, now)

	res := refreshResult{Note: "Up to date"}
	record := true
	switch {
	case len(problems) > 0:
		res = refreshResult{Note: strings.Join(problems, "; "), Warn: true}
	case updatedCur:
		res.Note = "Service updated from Connexion at " + now.Format("15:04")
	case picked != "":
		res.Note = "Loaded today's " + picked + " service"
	case len(todo) > 0:
		res.Note = "Today's services saved on this computer"
	default:
		record = false
	}

	a.setToday(list)
	a.setState(func(s *SyncState) {
		s.Online, s.Busy = true, false
		s.Problem = ""
		if len(problems) > 0 {
			s.Problem = res.Note
		}
		if record {
			s.Note, s.Warn, s.NoteAt = res.Note, res.Warn, now.Format(time.RFC3339Nano)
		}
	})
	return res
}

// refreshFailed handles a check that couldn't complete (offline, wrong token...).
// Whatever is saved on this computer still works, including picking today's service.
func (a *App) refreshFailed(err error, today string, now time.Time) refreshResult {
	offline := errors.Is(err, errOffline)
	problem := err.Error()
	if offline {
		problem = "Offline: using the copies saved on this computer"
	}
	var list []ListedService
	for _, c := range a.cachedList() {
		if c.Date == today {
			list = append(list, c)
		}
	}
	sortServices(list)
	a.autoPick(list, today, now)
	a.setToday(list)
	a.setState(func(s *SyncState) { s.Online, s.Busy, s.Problem = !offline, false, problem })
	return refreshResult{Note: problem, Warn: true}
}

// autoPick loads the right one of today's services unless the operator has
// already chosen, or a service from today is already on screen.
func (a *App) autoPick(list []ListedService, today string, now time.Time) string {
	a.auto.mu.Lock()
	manual := a.auto.manualDay == today
	a.auto.mu.Unlock()
	if manual || len(list) == 0 {
		return ""
	}
	cur := a.hub.CurrentServiceID()
	for _, sv := range list {
		if sv.ID == cur {
			return ""
		}
	}
	id, label := pickByTime(list, now)
	b, err := a.loadBundle(id)
	if err != nil {
		return ""
	}
	a.hub.SetBundle(b, "cloud")
	a.saveLast(id)
	return label
}

func (a *App) needsFetch(sv ListedService) bool {
	if sv.Hash == "" || a.cachedHash(sv.ID) != sv.Hash {
		return true
	}
	b, err := a.loadBundle(sv.ID)
	if err != nil {
		return true
	}
	if a.missingMedia(b) == 0 {
		return false
	}
	// Media that is still missing is retried now and then, not on every check.
	a.auto.mu.Lock()
	defer a.auto.mu.Unlock()
	if a.auto.mediaTried == nil {
		a.auto.mediaTried = map[int]time.Time{}
	}
	if time.Since(a.auto.mediaTried[sv.ID]) < 2*time.Minute {
		return false
	}
	a.auto.mediaTried[sv.ID] = time.Now()
	return true
}

func (a *App) cachedHash(id int) string {
	raw, err := os.ReadFile(a.bundlePath(id))
	if err != nil {
		return ""
	}
	var h struct {
		Hash string `json:"hash"`
	}
	if json.Unmarshal(raw, &h) != nil {
		return ""
	}
	return h.Hash
}

// cachedList describes every service saved on this computer.
func (a *App) cachedList() []ListedService {
	var out []ListedService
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
		out = append(out, ListedService{ID: b.Service.ID, Date: b.Service.Date, Time: b.Service.Time,
			Series: b.Service.Series, Reading: b.Service.Reading, Items: len(b.Items), Hash: b.Hash, Cached: true})
	}
	return out
}

func (a *App) fetchList(from, to string, hashes bool) ([]ListedService, error) {
	path := "/api/presentation/services?from=" + from + "&to=" + to
	if hashes {
		path += "&hashes=1"
	}
	raw, err := a.apiGet(path, a.listClient)
	if err != nil {
		return nil, err
	}
	var resp struct {
		Version  int             `json:"version"`
		Services []ListedService `json:"services"`
	}
	if err := json.Unmarshal(raw, &resp); err != nil || resp.Version != 1 {
		return nil, errors.New("Connexion sent a service list this app can't read. Update Connexion Present")
	}
	if resp.Services == nil {
		resp.Services = []ListedService{}
	}
	return resp.Services, nil
}

func (a *App) setToday(list []ListedService) {
	if list == nil {
		list = []ListedService{}
	}
	a.setState(func(s *SyncState) { s.Today = list })
}

// setState changes the shared sync state and tells every screen if it changed.
func (a *App) setState(f func(*SyncState)) {
	a.auto.mu.Lock()
	f(&a.auto.st)
	st := a.auto.st
	a.auto.mu.Unlock()
	st.Today = stripHashes(st.Today)
	a.hub.SetSync(st)
}

func stripHashes(in []ListedService) []ListedService {
	out := make([]ListedService, len(in))
	for i, s := range in {
		s.Hash = ""
		out[i] = s
	}
	return out
}

// ── ordering ────────────────────────────────────────────────────────────────

var timeRe = regexp.MustCompile(`^\s*(\d{1,2})\s*[hH:.]?\s*(\d{2})`)

// minutesOf reads "09h00", "9:00", "18.30" as minutes after midnight (-1 if unreadable).
func minutesOf(t string) int {
	m := timeRe.FindStringSubmatch(t)
	if m == nil {
		return -1
	}
	var h, mi int
	fmt.Sscanf(m[1], "%d", &h)
	fmt.Sscanf(m[2], "%d", &mi)
	return h*60 + mi
}

func sortServices(l []ListedService) {
	sort.SliceStable(l, func(i, j int) bool {
		if l[i].Date != l[j].Date {
			return l[i].Date < l[j].Date
		}
		return minutesOf(l[i].Time) < minutesOf(l[j].Time)
	})
}

// pickByTime chooses the service that is on now, or the next one to start;
// once all of today's are over, the last one.
func pickByTime(list []ListedService, now time.Time) (int, string) {
	nowMin := now.Hour()*60 + now.Minute()
	last := list[0]
	for _, s := range list {
		m := minutesOf(s.Time)
		if m < 0 {
			continue
		}
		last = s
		if m+serviceMinutes > nowMin {
			return s.ID, s.Time
		}
	}
	return last.ID, last.Time
}

// ── HTTP handlers ───────────────────────────────────────────────────────────

func isJSON(r *http.Request) bool {
	return strings.HasPrefix(r.Header.Get("Content-Type"), "application/json")
}

// handleRefresh is the "Sync now" button.
func (a *App) handleRefresh(w http.ResponseWriter, r *http.Request) {
	if !isJSON(r) {
		httpError(w, http.StatusBadRequest, "invalid request")
		return
	}
	res := a.refresh(true)
	writeJSON(w, map[string]any{"ok": true, "note": res.Note, "warn": res.Warn})
}

// handleOpen loads a service chosen by the operator: fresh from Connexion if it
// can be reached, otherwise the copy saved on this computer.
func (a *App) handleOpen(w http.ResponseWriter, r *http.Request) {
	id, ok := readServiceID(w, r)
	if !ok {
		return
	}
	a.auto.syncMu.Lock()
	defer a.auto.syncMu.Unlock()
	a.noteManual()

	b, raw, err := a.fetchBundle(id)
	if err == nil {
		if serr := a.saveBundle(id, raw); serr != nil {
			log.Printf("could not cache service %d: %v", id, serr)
		}
		rep := a.syncMedia(b)
		a.hub.SetBundle(b, "cloud")
		a.saveLast(id)
		note, good := rep.note()
		writeJSON(w, map[string]any{"ok": true, "note": note, "warn": !good})
		return
	}
	cb, cerr := a.loadBundle(id)
	if cerr != nil {
		httpError(w, http.StatusBadGateway, err.Error())
		return
	}
	a.hub.SetBundle(cb, "cache")
	a.saveLast(id)
	note := err.Error() + ". Loaded the saved copy"
	if n := a.missingMedia(cb); n > 0 {
		note += fmt.Sprintf(", but %d media file(s) aren't on this computer", n)
	}
	writeJSON(w, map[string]any{"ok": true, "note": note, "warn": true})
}

// handleServices feeds the menu: today's services, what's coming, what's saved.
func (a *App) handleServices(w http.ResponseWriter, r *http.Request) {
	today := time.Now().Format(dateFmt)
	cached := a.cachedList()
	saved := map[int]bool{}
	for _, c := range cached {
		saved[c.ID] = true
	}
	mark := func(in []ListedService) []ListedService {
		out := make([]ListedService, 0, len(in))
		for _, s := range in {
			s.Hash, s.Cached = "", saved[s.ID]
			out = append(out, s)
		}
		return out
	}

	a.auto.mu.Lock()
	todayList := append([]ListedService{}, a.auto.st.Today...)
	upcoming := append([]ListedService{}, a.auto.upcoming...)
	a.auto.mu.Unlock()

	have := map[int]bool{}
	for _, s := range todayList {
		have[s.ID] = true
	}
	for _, s := range upcoming {
		have[s.ID] = true
	}
	var earlier []ListedService
	for _, c := range cached {
		switch {
		case have[c.ID]:
		case c.Date > today:
			upcoming = append(upcoming, c)
		case c.Date == today:
			todayList = append(todayList, c)
		default:
			earlier = append(earlier, c)
		}
	}
	sortServices(todayList)
	sortServices(upcoming)
	sort.SliceStable(earlier, func(i, j int) bool {
		if earlier[i].Date != earlier[j].Date {
			return earlier[i].Date > earlier[j].Date
		}
		return minutesOf(earlier[i].Time) > minutesOf(earlier[j].Time)
	})
	if len(earlier) > 40 {
		earlier = earlier[:40]
	}
	writeJSON(w, map[string]any{"today": mark(todayList), "upcoming": mark(upcoming), "earlier": mark(earlier)})
}
