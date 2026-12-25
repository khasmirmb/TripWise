<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** One demo account per role, for local use only. Safe to run again: it resets these accounts and adds no copies. */
class UsersSeeder extends Seeder
{
    public function run(): void
    {
        // users.type => [email, first name, last name]
        $accounts = [
            1 => ['admin@gmail.com', 'Admin', 'Admin'],
            0 => ['staff@gmail.com', 'Staff', 'Staff'],
            2 => ['ticketing@gmail.com', 'Demo', 'Ticketing'],
            3 => ['boarding@gmail.com', 'Demo', 'Boarding'],
            4 => ['cargo@gmail.com', 'Demo', 'Cargo'],
            5 => ['operations@gmail.com', 'Demo', 'Operations'],
            6 => ['finance@gmail.com', 'Demo', 'Finance'],
            7 => ['support@gmail.com', 'Demo', 'Support'],
        ];

        $password = Hash::make('123');

        foreach ($accounts as $type => [$email, $firstname, $lastname]) {
            User::unguarded(fn () => User::updateOrCreate(['email' => $email], [
                'firstname' => $firstname,
                'lastname' => $lastname,
                'type' => $type,
                'password' => $password,
            ]));
        }
    }
}
