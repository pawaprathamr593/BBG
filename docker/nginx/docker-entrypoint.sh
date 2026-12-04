#!/bin/sh
set -eu

export APP_DOMAIN="${APP_DOMAIN:-_}"

TLS_CERT="/etc/letsencrypt/live/${APP_DOMAIN}/fullchain.pem"
TLS_KEY="/etc/letsencrypt/live/${APP_DOMAIN}/privkey.pem"

if [ "${APP_DOMAIN}" != "_" ] && [ -f "${TLS_CERT}" ] && [ -f "${TLS_KEY}" ]; then
  echo "BBG Nginx: enabling HTTPS for ${APP_DOMAIN}"
  envsubst '${APP_DOMAIN}' < /etc/nginx/templates/prod-tls.conf.template > /etc/nginx/conf.d/default.conf
else
  echo "BBG Nginx: starting in HTTP mode for ${APP_DOMAIN} (no TLS cert found at ${TLS_CERT})"
  envsubst '${APP_DOMAIN}' < /etc/nginx/templates/prod-http.conf.template > /etc/nginx/conf.d/default.conf
fi

exec nginx -g 'daemon off;'
