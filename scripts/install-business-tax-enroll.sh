#!/bin/bash
set -e
BASE=/tmp/herohub-biz-tax
ROOT=/var/www/herohub
sudo cp -f "$BASE/BusinessEnrollmentController.php" "$ROOT/app/Http/Controllers/Admin/BusinessEnrollmentController.php"
sudo cp -f "$BASE/BusinessEnrollmentService.php" "$ROOT/app/Services/BusinessEnrollmentService.php"
sudo cp -f "$BASE/index.blade.php" "$ROOT/resources/views/admin/business-enrollment/index.blade.php"
sudo chown www-data:www-data \
  "$ROOT/app/Http/Controllers/Admin/BusinessEnrollmentController.php" \
  "$ROOT/app/Services/BusinessEnrollmentService.php" \
  "$ROOT/resources/views/admin/business-enrollment/index.blade.php"
cd "$ROOT"
sudo -u www-data php artisan view:clear
echo DONE
