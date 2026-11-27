#!/bin/bash
set -e
BASE=/tmp/herohub-tax-admin
ROOT=/var/www/herohub
sudo cp -f "$BASE/web.php" "$ROOT/routes/web.php"
sudo cp -f "$BASE/WalkInEnrollmentController.php" "$ROOT/app/Http/Controllers/Admin/WalkInEnrollmentController.php"
sudo cp -f "$BASE/show.blade.php" "$ROOT/resources/views/admin/companies/show.blade.php"
sudo cp -f "$BASE/index.blade.php" "$ROOT/resources/views/admin/enrollment/index.blade.php"
sudo chown www-data:www-data \
  "$ROOT/routes/web.php" \
  "$ROOT/app/Http/Controllers/Admin/WalkInEnrollmentController.php" \
  "$ROOT/resources/views/admin/companies/show.blade.php" \
  "$ROOT/resources/views/admin/enrollment/index.blade.php"
cd "$ROOT"
sudo -u www-data php artisan view:clear
sudo -u www-data php artisan route:clear
echo DONE
