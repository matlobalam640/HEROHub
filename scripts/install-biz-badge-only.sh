#!/bin/bash
set -e
BASE=/tmp/herohub-biz-badge
ROOT=/var/www/herohub
sudo cp -f "$BASE/portal.blade.php" "$ROOT/resources/views/business/portal.blade.php"
sudo cp -f "$BASE/payments-index.blade.php" "$ROOT/resources/views/business/payments/index.blade.php"
sudo cp -f "$BASE/web.php" "$ROOT/routes/web.php"
sudo cp -f "$BASE/PaymentHistoryController.php" "$ROOT/app/Http/Controllers/Business/PaymentHistoryController.php"
sudo chown www-data:www-data \
  "$ROOT/resources/views/business/portal.blade.php" \
  "$ROOT/resources/views/business/payments/index.blade.php" \
  "$ROOT/routes/web.php" \
  "$ROOT/app/Http/Controllers/Business/PaymentHistoryController.php"
cd "$ROOT"
sudo -u www-data php artisan view:clear
sudo -u www-data php artisan route:clear
echo DONE
