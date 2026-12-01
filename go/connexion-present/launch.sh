#!/bin/bash

# Start Connexion Present
/var/www/connexion/go/connexion-present/connexion-present &
SERVER_PID=$!

# Wait for the server to become available
for i in {1..30}; do
    if curl -s http://localhost:8080 > /dev/null; then
        break
    fi
    sleep 1
done

# Launch Chromium in full-screen kiosk mode
chromium --kiosk --no-first-run http://localhost:8080

# Stop the server when Chromium closes
kill $SERVER_PID 2>/dev/null