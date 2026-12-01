#!/bin/sh
# Scheduler container: releases expired seat holds every minute (BR-03).
# Holds are also checked lazily, so a missed run never sells a seat twice; it only keeps the seat map fresh.
set -e

while true; do
    php bin/console app:holds:release --no-interaction || echo "app:holds:release failed, retrying in 60 s" >&2
    sleep 60
done
