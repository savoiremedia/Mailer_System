#!/bin/bash
PROJECT_DIR="/home/nitesh/Desktop/Projects/AADi Mailer"
PORT=8001
URL="http://localhost:$PORT"
fuser -k ${PORT}/tcp 2>/dev/null
cd "$PROJECT_DIR"
php -S localhost:$PORT > /tmp/aadi_mailer.log 2>&1 &
sleep 1
xdg-open "$URL"
