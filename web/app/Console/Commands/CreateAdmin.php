<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'cbt:admin {username} {--name= : Nama administrator}';

    protected $description = 'Buat akun administrator melalui terminal aman. Kata sandi tidak diterima lewat argumen.';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Gunakan terminal interaktif.');

            return self::FAILURE;
        }
        $values = [
            'username' => strtolower($this->argument('username')),
            'name' => $this->option('name') ?: $this->ask('Nama lengkap'),
            'password' => $this->secret('Kata sandi (minimal 14 karakter)'),
            'password_confirmation' => $this->secret('Ulangi kata sandi'),
        ];
        $validator = Validator::make($values, [
            'username' => ['required', 'regex:/^[a-z0-9_.-]{3,64}$/D', 'unique:users'],
            'name' => 'required|string|max:150',
            'password' => 'required|string|min:14|confirmed',
        ]);
        if ($validator->fails() || strlen((string) $values['password']) > 72) {
            $this->error($validator->errors()->first() ?: 'Kata sandi maksimal 72 bita.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($values) {
            unset($values['password_confirmation']);
            $values['password'] = Hash::make($values['password']);
            $user = User::create($values + ['must_change' => false]);
            $user->setRoles(['developer']);
            Audit::record('administrator.dibuat', $user->id);
        });
        $this->info('Administrator berhasil dibuat.');

        return self::SUCCESS;
    }
}
