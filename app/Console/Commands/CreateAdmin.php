<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:create 
                            {--name= : Admin name}
                            {--username= : Admin username}
                            {--email= : Admin email}
                            {--gmail= : Admin gmail}
                            {--password= : Admin password}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new admin user account';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info('Creating Admin Account...');
        $this->newLine();

        // Get inputs
        $name = $this->option('name') ?: $this->ask('Enter admin name');
        $username = $this->option('username') ?: $this->ask('Enter admin username');
        $email = $this->option('email') ?: $this->ask('Enter admin email');
        $gmail = $this->option('gmail') ?: $this->ask('Enter admin Gmail (for password reset)');
        $password = $this->option('password') ?: $this->secret('Enter admin password (min 6 characters)');

        // Validate inputs
        $validator = Validator::make([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'gmail' => $gmail,
            'password' => $password,
        ], [
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:50|unique:users,username|regex:/^[a-zA-Z0-9_]+$/',
            'email' => 'required|email|unique:users,email',
            'gmail' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        if ($validator->fails()) {
            $this->error('Validation errors:');
            foreach ($validator->errors()->all() as $error) {
                $this->error('  - ' . $error);
            }
            return Command::FAILURE;
        }

        try {
            // Create admin user
            $admin = new User();
            $admin->name = trim($name);
            $admin->username = $username;
            $admin->email = strtolower($email);
            $admin->gmail = strtolower($gmail);
            $admin->password = $password; // Will be hashed by mutator
            $admin->role = 'admin';
            $admin->email_verified = true; // Admins are auto-verified
            $admin->email_verified_at = now();
            $admin->save();

            $this->newLine();
            $this->info('✅ Admin account created successfully!');
            $this->newLine();
            $this->table(
                ['Field', 'Value'],
                [
                    ['ID', $admin->id],
                    ['Name', $admin->name],
                    ['Username', $admin->username],
                    ['Email', $admin->email],
                    ['Role', $admin->role],
                    ['Email Verified', $admin->email_verified ? 'Yes' : 'No'],
                ]
            );

            $this->newLine();
            $this->comment('You can now login with this admin account.');
            $this->comment('Login URL: http://localhost:8000');

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error('Failed to create admin account: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}

