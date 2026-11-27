#!/bin/bash
set -e
BASE=/tmp/herohub-activate-manual
ROOT=/var/www/herohub
sudo cp -f "$BASE/WalkInEnrollmentService.php" "$ROOT/app/Services/WalkInEnrollmentService.php"
sudo cp -f "$BASE/WalkInEnrollmentController.php" "$ROOT/app/Http/Controllers/Admin/WalkInEnrollmentController.php"
sudo cp -f "$BASE/web.php" "$ROOT/routes/web.php"
sudo cp -f "$BASE/membership-show.blade.php" "$ROOT/resources/views/portal/membership-show.blade.php"
sudo chown www-data:www-data \
  "$ROOT/app/Services/WalkInEnrollmentService.php" \
  "$ROOT/app/Http/Controllers/Admin/WalkInEnrollmentController.php" \
  "$ROOT/routes/web.php" \
  "$ROOT/resources/views/portal/membership-show.blade.php"
cd "$ROOT"
sudo -u www-data php artisan view:clear
sudo -u www-data php artisan route:clear
echo DONE
