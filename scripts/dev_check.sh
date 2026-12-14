#!/usr/bin/env zsh
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT_DIR"

echo "=== 1. PHP Syntax Check ==="
find public src index.php -name "*.php" | while read -r f; do
  php -l "$f" >/dev/null
done
echo "PHP syntax OK"

echo "=== 2. JS Syntax Check ==="
NODE_BIN="${NODE_BIN:-$(command -v node || echo "$HOME/.nvm/versions/node/v24.20.0/bin/node")}"
if [[ -x "$NODE_BIN" ]]; then
  for jf in public/admin/admin.js public/assets/js/*.js; do
    "$NODE_BIN" --check "$jf"
  done
  echo "JS syntax OK"
else
  echo "Node not found, skipping JS check"
fi

echo "=== 3. Native Dialog Check (Must be zero alert/confirm/prompt) ==="
if grep -rn "\balert(\|\bconfirm(\|\bprompt(" public/ src/Views/ | grep -v "vendor/" | grep -v "typeof Swal === 'undefined'"; then
  echo "ERROR: Found native alert/confirm/prompt!"
  exit 1
else
  echo "Zero native dialogs (SweetAlert2 enforced)"
fi

echo "=== 4. PostgreSQL Connectivity & Counts ==="
psql -U cangsalak -d gps_tracking -c "
SELECT 'users' AS tbl, COUNT(*) AS cnt FROM users
UNION ALL SELECT 'roles', COUNT(*) FROM roles
UNION ALL SELECT 'system_settings', COUNT(*) FROM system_settings
UNION ALL SELECT 'training_sessions', COUNT(*) FROM training_sessions;
"

echo "=== 5. Integration Tests (Self-Contained) ==="
PYTHON_BIN="${PYTHON_BIN:-/Library/Frameworks/Python.framework/Versions/3.12/bin/python3}"
"$PYTHON_BIN" tests/test_3state_and_activity.py

echo "=== ALL CHECKS PASSED ==="
