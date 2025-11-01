<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UsersSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('users')->insert([
            'email'=>'admin@demo',
            'password'=>Hash::make('password'),
            'role'=>'admin',
        ]);
        DB::table('users')->insert([
            'email'=>'agent@demo',
            'password'=>Hash::make('password'),
            'role'=>'agent',
        ]);
        DB::table('users')->insert([
            'email'=>'user@demo',
            'password'=>Hash::make('password'),
            'role'=>'user',
        ]);
    }
}
