# Connexion Present

Local presentation server for Connexion. One self-contained program: serves the control and output pages (embedded), relays slide changes to every connected screen, and caches services so projection survives internet outages.

## Run
1. Start it once; it writes `config.json`. Set `base_url` (your Connexion site) and `token` (the `presentation_token` setting in Connexion).
2. Start it again, open http://localhost:8080/ (control) and http://localhost:8080/output (projector window).
3. In OBS, add a Browser Source: `http://localhost:8080/output?mode=transparent` (1920x1080).

Phones/tablets: set `"listen": ":8080"` and browse to `http://<this-PC-IP>:8080/`. Allow the firewall prompt. Anyone on the network can then control it, so use a trusted network.

Optional: put `logo.png` in the data folder for the Logo button.

## Build (needs Go 1.22+, no other dependencies)
    go build -ldflags "-s -w" -o connexion-present .
    GOOS=windows GOARCH=amd64 go build -ldflags "-s -w" -o connexion-present.exe .
