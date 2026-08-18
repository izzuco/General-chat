#!/usr/bin/env bash
# Fix WordPress plugin-update write failures on a typical AWS host.
# Run as a sudo-capable user on the instance. Edit WP_ROOT first.
set -euo pipefail

# Bitnami Lightsail / marketplace: /opt/bitnami/wordpress  (content often also in /bitnami/wordpress)
# Amazon Linux + Apache:            /var/www/html
# Ubuntu + nginx:                   /var/www/wordpress
WP_ROOT="${WP_ROOT:-/opt/bitnami/wordpress}"

if [[ ! -f "${WP_ROOT}/wp-config.php" ]]; then
  echo "wp-config.php not found at ${WP_ROOT}. Set WP_ROOT to the WordPress root and rerun."
  echo "Examples:"
  echo "  WP_ROOT=/var/www/html sudo -E $0"
  echo "  WP_ROOT=/home/bitnami/stack/wordpress sudo -E $0"
  exit 1
fi

detect_web_user() {
  if id daemon >/dev/null 2>&1 && [[ -d /opt/bitnami ]]; then
    echo "bitnami:daemon"
    return
  fi
  if id www-data >/dev/null 2>&1; then
    echo "www-data:www-data"
    return
  fi
  if id apache >/dev/null 2>&1; then
    echo "apache:apache"
    return
  fi
  if id nginx >/dev/null 2>&1; then
    echo "nginx:nginx"
    return
  fi
  echo "UNKNOWN"
}

OWNER="${WEB_OWNER:-$(detect_web_user)}"
if [[ "${OWNER}" == "UNKNOWN" ]]; then
  echo "Could not detect the PHP/web user. Set WEB_OWNER=user:group and rerun."
  exit 1
fi

echo "WordPress root: ${WP_ROOT}"
echo "Owner:group:    ${OWNER}"

sudo chown -R "${OWNER}" "${WP_ROOT}/wp-content"
if [[ -d /bitnami/wordpress/wp-content ]]; then
  sudo chown -R "${OWNER}" /bitnami/wordpress/wp-content
fi

sudo find "${WP_ROOT}/wp-content" -type d -exec chmod 775 {} \;
sudo find "${WP_ROOT}/wp-content" -type f -exec chmod 664 {} \;
sudo chmod 640 "${WP_ROOT}/wp-config.php" || true

mkdir -p "${WP_ROOT}/wp-content/upgrade" "${WP_ROOT}/wp-content/tmp" "${WP_ROOT}/wp-content/mu-plugins"
sudo chown -R "${OWNER}" "${WP_ROOT}/wp-content/upgrade" "${WP_ROOT}/wp-content/tmp" "${WP_ROOT}/wp-content/mu-plugins"
sudo chmod 775 "${WP_ROOT}/wp-content/upgrade" "${WP_ROOT}/wp-content/tmp" "${WP_ROOT}/wp-content/mu-plugins"

if ! grep -q "FS_METHOD" "${WP_ROOT}/wp-config.php"; then
  echo "Add this line to wp-config.php above “That's all, stop editing”:"
  echo "  define('FS_METHOD', 'direct');"
fi

echo "Done. Retry Dashboard → Plugins → Update. If this host is behind an Auto Scaling group, repeat on every instance or use EFS for wp-content."
