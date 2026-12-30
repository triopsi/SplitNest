#!/bin/bash
set -euo pipefail

server_pid=''
scheduler_pid=''

# Stop the scheduler's complete process group, including an active schedule:run.
# Apache keeps its normal graceful-stop signal; terminate leftovers after its parent exits.
shutdown() {
    trap '' TERM INT WINCH
    if [[ -n "$scheduler_pid" ]]; then
        kill -TERM -- "-$scheduler_pid" 2>/dev/null || true
    fi
    if [[ -n "$server_pid" ]]; then
        kill -WINCH "$server_pid" 2>/dev/null || true
        wait "$server_pid" 2>/dev/null || true
        kill -TERM -- "-$server_pid" 2>/dev/null || true
    fi
    if [[ -n "$scheduler_pid" ]]; then
        wait "$scheduler_pid" 2>/dev/null || true
    fi
}

trap shutdown EXIT
trap 'exit 0' TERM INT WINCH

# Separate process groups let Docker stop nested PHP/shell processes as well.
setsid docker-php-entrypoint "$@" &
server_pid=$!
setsid php /var/www/html/artisan schedule:work --no-interaction &
scheduler_pid=$!
printf '%s\n' '[SplitNest] Apache and the Laravel scheduler started.'

if wait -n "$server_pid" "$scheduler_pid"; then
    status=1
else
    status=$?
fi
printf '%s\n' '[SplitNest] A required process exited; stopping the container.' >&2
exit "$status"
