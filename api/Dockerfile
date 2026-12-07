# dfc-api: small PHP service for the marketing site's server-side features.
# The web service (Caddy) proxies /api/* and the client dashboard at /login/* here over
# Railway's private network. Secrets come from Railway variables, never from this public repo.
FROM php:8.3-cli-alpine
# public = what the router serves; dash = the client dashboard (outside the web root).
COPY public /app
COPY dash /dash
# A few PHP workers, so a slow AI request never holds up the dashboard or the smart search.
ENV PHP_CLI_SERVER_WORKERS=4
# [::] listens on IPv6 (Railway private networking) and IPv4. The dashboard's scheduler
# (monthly report jobs + status heartbeat) runs beside the web server in the same container,
# because it needs this service's /data volume.
CMD ["sh", "-c", "php -d display_errors=0 -d log_errors=1 /dash/cron.php & exec php -d post_max_size=16M -d memory_limit=256M -d display_errors=0 -d log_errors=1 -S [::]:${PORT:-8080} -t /app /app/index.php"]
