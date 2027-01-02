<?php

namespace App\Support;

/**
 * The SMS with a student's Parent App login (username + password).
 * The app link is added only when PARENT_APP_LINK is set.
 */
class StudentLoginSms
{
    public static function message(string $username, string $password): string
    {
        $link = trim((string) config('services.parent_hub.app_link'));

        return InstituteInfo::name() . " - Parent App login\n\n"
            . "Username: {$username}\n"
            . "Password: {$password}\n"
            . ($link !== '' ? "\nApp: {$link}\n" : '')
            . "\nPlease keep these details safe.";
    }

    /** 8 characters, easy to type: 4 letters + 4 numbers (no O/0, I/1, L) */
    public static function newPassword(): string
    {
        $letters = 'ABCDEFGHJKMNPQRSTUVWXYZ';
        $digits = '23456789';
        $password = '';

        for ($i = 0; $i < 4; $i++) {
            $password .= $letters[random_int(0, strlen($letters) - 1)];
        }
        for ($i = 0; $i < 4; $i++) {
            $password .= $digits[random_int(0, strlen($digits) - 1)];
        }

        return $password;
    }
}
