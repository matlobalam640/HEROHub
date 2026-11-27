#!/bin/bash
set -e
BASE=/tmp/herohub-cust-tax
ROOT=/var/www/herohub
sudo cp -f "$BASE/Membership.php" "$ROOT/app/Models/Membership.php"
sudo cp -f "$BASE/Company.php" "$ROOT/app/Models/Company.php"
sudo cp -f "$BASE/WalkInEnrollmentService.php" "$ROOT/app/Services/WalkInEnrollmentService.php"
sudo cp -f "$BASE/BusinessEnrollmentService.php" "$ROOT/app/Services/BusinessEnrollmentService.php"
sudo cp -f "$BASE/show.blade.php" "$ROOT/resources/views/customer/membership/show.blade.php"
sudo cp -f "$BASE/payments.blade.php" "$ROOT/resources/views/customer/membership/payments.blade.php"
sudo chown www-data:www-data \
  "$ROOT/app/Models/Membership.php" \
  "$ROOT/app/Models/Company.php" \
  "$ROOT/app/Services/WalkInEnrollmentService.php" \
  "$ROOT/app/Services/BusinessEnrollmentService.php" \
  "$ROOT/resources/views/customer/membership/show.blade.php" \
  "$ROOT/resources/views/customer/membership/payments.blade.php"
cd "$ROOT"
sudo -u www-data php artisan view:clear
echo DONE
