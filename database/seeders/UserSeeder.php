<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('User seeding is restricted to local and testing environments.');
        }

        $attributes = Validator::make(config('seeding.user'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:128'],
        ])->validate();

        // Never reset an existing owner's password or security settings on rerun.
        User::firstOrCreate(['email' => $attributes['email']], $attributes);
    }
}
