<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

final class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email=trim((string)env('BOOTSTRAP_ADMIN_EMAIL',''));
        $password=(string)env('BOOTSTRAP_ADMIN_PASSWORD','');
        if($email==='' && $password==='') return;
        // 12 characters is the application-wide minimum (registration, reset and password change all enforce it).
        if(!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<12) throw new RuntimeException('Set a valid BOOTSTRAP_ADMIN_EMAIL and a 12+ character BOOTSTRAP_ADMIN_PASSWORD in the private deployment environment.');
        $existing=DB::table('users')->where('email',$email)->first();
        if($existing) {
            if($existing->role!=='main_admin') throw new RuntimeException('Bootstrap email already belongs to a non-admin user; refusing role escalation.');
            return;
        }
        DB::table('users')->insert(['name'=>'Platform Administrator','email'=>$email,'role'=>'main_admin','password'=>Hash::make($password),'verified_at'=>now(),'email_verified_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
    }
}
