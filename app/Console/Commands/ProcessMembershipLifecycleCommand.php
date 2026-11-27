<?php

namespace App\Console\Commands;

use App\Services\MembershipLifecycleService;
use Illuminate\Console\Command;

class ProcessMembershipLifecycleCommand extends Command
{
    protected $signature = 'memberships:process-lifecycle';

    protected $description = 'Promote scheduled memberships to ACTIVE and send incomplete-enrollment reminders';

    public function handle(MembershipLifecycleService $lifecycle): int
    {
        $scheduled = $lifecycle->promotePendingActivationToScheduled();
        $activated = $lifecycle->activateDueMemberships();
        $reminders = $lifecycle->sendIncompleteEnrollmentReminders();

        $this->info("Scheduled promotions: {$scheduled}");
        $this->info("Activated: {$activated}");
        $this->info("Enrollment reminders sent: {$reminders}");

        return self::SUCCESS;
    }
}
