<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TestMailCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'gamezygo:test-mail {email? : Destination email address to receive test email}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send a test email via configured SMTP (Resend/Brevo/etc.) to verify mail configuration';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $targetEmail = $this->argument('email') ?: config('mail.from.address');

        if (! $targetEmail) {
            $this->error('Target email address is required. Provide it as an argument or set MAIL_FROM_ADDRESS in .env.');

            return Command::FAILURE;
        }

        $mailer = config('mail.default');
        $host = config('mail.mailers.smtp.host');
        $port = config('mail.mailers.smtp.port');
        $username = config('mail.mailers.smtp.username');
        $encryption = config('mail.mailers.smtp.encryption');
        $fromAddress = config('mail.from.address');
        $fromName = config('mail.from.name');

        $this->info("Preparing to send test email to: [{$targetEmail}]...");
        $this->line('Checking SMTP configuration:');
        $this->line("- Mailer:     {$mailer}");
        $this->line("- Host:       {$host}");
        $this->line("- Port:       {$port}");
        $this->line("- Encryption: {$encryption}");
        $this->line("- Username:   {$username}");
        $this->line("- From:       {$fromAddress} ({$fromName})");

        try {
            Mail::raw(
                "Halo!\n\nEmail ini adalah tes pengiriman otomatis dari Gamezygo backend via SMTP ({$host}).\n\nJika Anda menerima email ini, berarti konfigurasi SMTP di file .env sudah 100% valid dan berfungsi dengan baik.\n\nWaktu pengiriman: ".now()->toDateTimeString()."\n\nSalam,\nGamezygo Engineering Team",
                function ($message) use ($targetEmail, $host) {
                    $message->to($targetEmail)
                        ->subject("✅ [Gamezygo] Tes Koneksi SMTP ({$host}) Berhasil");
                }
            );

            $this->newLine();
            $this->info("SUCCESS: Test email successfully sent to [{$targetEmail}]!");
            $this->line('Silakan periksa kotak masuk (Inbox atau Spam) email tujuan.');

            return Command::SUCCESS;
        } catch (Throwable $e) {
            $this->newLine();
            $this->error("FAILED: Gagal mengirim email via SMTP ({$host}).");
            $this->error('Error Message: '.$e->getMessage());

            $this->newLine();
            $this->warn('Petunjuk Troubleshooting:');
            $this->line('1. Jika menggunakan Resend (smtp.resend.com):');
            $this->line('   - Pastikan MAIL_USERNAME=resend');
            $this->line('   - Pastikan MAIL_PASSWORD berisi API Key Resend berawalan "re_..."');
            $this->line('   - Jika domain belum diverifikasi di Resend, gunakan MAIL_FROM_ADDRESS="onboarding@resend.dev"');
            $this->line('   - Catatan Resend Sandbox: onboarding@resend.dev hanya dapat mengirim ke email akun Resend Anda.');
            $this->line('2. Pastikan port (465 SSL atau 587 TLS) tidak diblokir oleh firewall/ISP.');

            return Command::FAILURE;
        }
    }
}
