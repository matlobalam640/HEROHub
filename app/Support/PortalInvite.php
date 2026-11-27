<?php

namespace App\Support;

use App\Mail\Membership\AdminMembershipEventMail;
use App\Mail\Membership\UserMembershipEventMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class PortalInvite
{
    /**
     * Human-readable temporary password (does not expire like reset tokens).
     * Example: Hero-K7m2x9P4
     */
    public static function generateTemporaryPassword(): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';

        $pick = static function (string $pool, int $count): string {
            $out = '';
            $max = strlen($pool) - 1;
            for ($i = 0; $i < $count; $i++) {
                $out .= $pool[random_int(0, $max)];
            }

            return $out;
        };

        return 'Hero-'.$pick($letters, 2).$pick($lower, 3).$pick($digits, 3);
    }

    /**
     * Set a new temporary password on the user and return the plain-text value for emailing.
     */
    public static function assignTemporaryPassword(User $user): string
    {
        $plain = self::generateTemporaryPassword();
        $user->forceFill([
            'password' => Hash::make($plain),
        ])->save();

        return $plain;
    }

    public static function loginUrl(): string
    {
        return route('login', [], true);
    }

    /**
     * Email portal sign-in credentials (email + temporary password) instead of an expiring reset link.
     *
     * @param  list<string>  $detailLines
     */
    public static function sendCredentialsInvite(
        User $user,
        string $subject,
        string $headline,
        array $detailLines = [],
        bool $issueNewPassword = true,
        string $actionLabel = 'Sign in to the portal',
        ?string $footerNote = null,
    ): ?string {
        $password = null;
        $lines = array_values($detailLines);

        if ($issueNewPassword) {
            $password = self::assignTemporaryPassword($user);
            $lines[] = 'Sign-in email: '.$user->email;
            $lines[] = 'Temporary password: '.$password;
            $lines[] = 'Use the button below to sign in. You can change your password after login from your profile.';
        } else {
            $lines[] = 'Sign-in email: '.$user->email;
            $lines[] = 'Use your existing portal password to sign in. If you forgot it, use “Forgot password” on the login page.';
        }

        self::sendUserInvite(
            user: $user,
            subject: $subject,
            headline: $headline,
            detailLines: $lines,
            actionUrl: self::loginUrl(),
            actionLabel: $actionLabel,
            footerNote: $footerNote ?? 'Keep this email private. If you did not expect this invitation, contact HERO support.',
        );

        return $password;
    }

    /**
     * Invite a member with temporary portal credentials.
     */
    public static function sendMemberPortalInvite(
        User $user,
        string $membershipNumber,
        ?string $planName = null,
        ?string $headline = null,
        bool $issueNewPassword = true,
    ): void {
        self::sendCredentialsInvite(
            user: $user,
            subject: 'Your HERO membership portal invitation',
            headline: $headline ?? 'Your membership is ready — sign in with the credentials below.',
            detailLines: array_values(array_filter([
                'Membership #: '.$membershipNumber,
                $planName ? 'Plan: '.$planName : null,
            ])),
            issueNewPassword: $issueNewPassword,
            actionLabel: 'Sign in to the portal',
        );
    }

    /**
     * @deprecated Use sendCredentialsInvite(). Kept for any leftover callers.
     */
    public static function passwordSetupUrl(User $user): ?string
    {
        return self::loginUrl();
    }

    /**
     * @param  list<string>  $detailLines
     */
    public static function sendUserInvite(
        User $user,
        string $subject,
        string $headline,
        array $detailLines,
        ?string $actionUrl,
        string $actionLabel = 'Sign in to the portal',
        ?string $footerNote = null,
    ): void {
        Mail::to($user->email)->queue(new UserMembershipEventMail(
            user: $user,
            subjectLine: $subject,
            headline: $headline,
            detailLines: $detailLines,
            actionUrl: $actionUrl,
            actionLabel: $actionLabel,
            footerNote: $footerNote ?? 'If you did not expect this invitation, contact HERO support.',
        ));
    }

    /**
     * @param  list<string>  $detailLines
     */
    public static function notifyAdmins(
        string $subject,
        string $headline,
        array $detailLines,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
    ): void {
        $adminEmails = User::role('admin')
            ->whereNotNull('email')
            ->pluck('email')
            ->filter(fn ($email) => is_string($email) && $email !== '')
            ->unique()
            ->values()
            ->all();

        foreach ($adminEmails as $adminEmail) {
            Mail::to($adminEmail)->queue(new AdminMembershipEventMail(
                subjectLine: $subject,
                headline: $headline,
                detailLines: $detailLines,
                actionUrl: $actionUrl,
                actionLabel: $actionLabel,
            ));
        }
    }
}
