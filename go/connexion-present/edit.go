package main

import (
	"bytes"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"strings"
)

// Changing the running order from the control page. Edits are written to
// Connexion, which stays the one source of truth, using a separate write token.
// The service is then pulled straight back, so the screen, Filament and the
// printed order of service all agree.

func (a *App) editEnabled() bool { return a.cfg.WriteToken != "" }

// editGate allows only the computer running the app, and only if a write token is set.
func (a *App) editGate(w http.ResponseWriter, r *http.Request, post bool) bool {
	if !requireLocal(w, r, post) {
		return false
	}
	if !a.editEnabled() {
		httpError(w, http.StatusForbidden, "Editing is switched off. Add write_token to config.json to turn it on")
		return false
	}
	return true
}

var errCantEdit = errors.New("Can't change the service without a connection to Connexion")

// apiSend calls Connexion with the write token and turns failures into plain words.
func (a *App) apiSend(method, path string, body any) ([]byte, error) {
	if a.cfg.BaseURL == "" || strings.Contains(a.cfg.BaseURL, "your-connexion-site") {
		return nil, errors.New("base_url in the config file still isn't set")
	}
	var rdr io.Reader
	if body != nil {
		raw, _ := json.Marshal(body)
		rdr = bytes.NewReader(raw)
	}
	req, err := http.NewRequest(method, a.cfg.BaseURL+path, rdr)
	if err != nil {
		return nil, errors.New("invalid address")
	}
	req.Header.Set("Authorization", "Bearer "+a.cfg.WriteToken)
	req.Header.Set("Accept", "application/json")
	if body != nil {
		req.Header.Set("Content-Type", "application/json")
	}
	resp, err := a.client.Do(req)
	if err != nil {
		return nil, errCantEdit
	}
	defer resp.Body.Close()
	data, _ := io.ReadAll(io.LimitReader(resp.Body, 4<<20))

	switch {
	case resp.StatusCode >= 200 && resp.StatusCode < 300:
		return data, nil
	case resp.StatusCode == http.StatusUnauthorized || resp.StatusCode == http.StatusForbidden:
		return nil, errors.New("Connexion rejected the write token. Check presentation_write_token in settings and write_token in config.json")
	case resp.StatusCode == http.StatusNotFound:
		return nil, errors.New("Not found, or the presentation module is switched off in Connexion")
	}
	var e struct {
		Message string `json:"message"`
	}
	if json.Unmarshal(data, &e) == nil && e.Message != "" {
		return nil, errors.New(e.Message)
	}
	return nil, fmt.Errorf("Connexion returned an error (HTTP %d)", resp.StatusCode)
}

func passthrough(w http.ResponseWriter, raw []byte, err error) {
	if err != nil {
		httpError(w, http.StatusBadGateway, err.Error())
		return
	}
	w.Header().Set("Content-Type", "application/json")
	w.Write(raw)
}

// handleEditSearch looks up songs, prayers, media, groups or Bible versions in Connexion.
func (a *App) handleEditSearch(w http.ResponseWriter, r *http.Request) {
	if !a.editGate(w, r, false) {
		return
	}
	q := url.Values{"type": {r.URL.Query().Get("type")}, "q": {r.URL.Query().Get("q")}}
	raw, err := a.apiSend("GET", "/api/presentation/search?"+q.Encode(), nil)
	passthrough(w, raw, err)
}

// handleEditBible checks a Bible reference and previews its text before it is added.
func (a *App) handleEditBible(w http.ResponseWriter, r *http.Request) {
	if !a.editGate(w, r, false) {
		return
	}
	q := url.Values{"ref": {r.URL.Query().Get("ref")}, "version": {r.URL.Query().Get("version")}}
	raw, err := a.apiSend("GET", "/api/presentation/bible/check?"+q.Encode(), nil)
	passthrough(w, raw, err)
}

// applyEdit sends one change for the service on screen, then pulls the result back in.
func (a *App) applyEdit(w http.ResponseWriter, method, suffix string, body any, done string) {
	id := a.hub.CurrentServiceID()
	if id == 0 {
		httpError(w, http.StatusConflict, "Open a service first")
		return
	}
	a.auto.syncMu.Lock()
	defer a.auto.syncMu.Unlock()

	raw, err := a.apiSend(method, fmt.Sprintf("/api/presentation/services/%d%s", id, suffix), body)
	if err != nil {
		httpError(w, http.StatusBadGateway, err.Error())
		return
	}
	var sent struct {
		ID int `json:"id"`
	}
	json.Unmarshal(raw, &sent)

	b, braw, ferr := a.fetchBundle(id)
	if ferr != nil {
		writeJSON(w, map[string]any{"ok": true, "id": sent.ID, "warn": true,
			"note": "Saved in Connexion, but the screen couldn't refresh yet: " + ferr.Error()})
		return
	}
	if serr := a.saveBundle(id, braw); serr != nil {
		fmt.Println("could not cache service:", serr)
	}
	note, good := a.syncMedia(b).note() // new media is fetched first, then the change goes live in one step
	a.hub.SetBundle(b, "cloud")
	if good {
		note = done
	}
	writeJSON(w, map[string]any{"ok": true, "id": sent.ID, "note": note, "warn": !good})
}

func (a *App) handleEditAdd(w http.ResponseWriter, r *http.Request) {
	if !a.editGate(w, r, true) {
		return
	}
	var req struct {
		Type      string `json:"type"`
		ContentID int    `json:"content_id"`
		Title     string `json:"title"`
		After     *int   `json:"after"` // an item's id; 0 = at the start; -1 = at the end
	}
	if decodeJSON(r, &req) != nil || req.Type == "" {
		httpError(w, http.StatusBadRequest, "invalid request")
		return
	}
	after := -1
	if req.After != nil {
		after = *req.After
	}
	a.applyEdit(w, "POST", "/items", map[string]any{
		"type": req.Type, "content_id": req.ContentID, "title": req.Title, "after": after,
	}, "Added")
}

func (a *App) handleEditMove(w http.ResponseWriter, r *http.Request) {
	if !a.editGate(w, r, true) {
		return
	}
	var req struct {
		Item  int `json:"item"`
		After int `json:"after"` // the item it should follow; 0 = move to the start
	}
	if decodeJSON(r, &req) != nil || req.Item <= 0 {
		httpError(w, http.StatusBadRequest, "invalid request")
		return
	}
	a.applyEdit(w, "POST", fmt.Sprintf("/items/%d/move", req.Item), map[string]any{"after": req.After}, "Moved")
}

func (a *App) handleEditRemove(w http.ResponseWriter, r *http.Request) {
	if !a.editGate(w, r, true) {
		return
	}
	var req struct {
		Item int `json:"item"`
	}
	if decodeJSON(r, &req) != nil || req.Item <= 0 {
		httpError(w, http.StatusBadRequest, "invalid request")
		return
	}
	a.applyEdit(w, "DELETE", fmt.Sprintf("/items/%d", req.Item), nil, "Removed")
}
