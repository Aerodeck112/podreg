<?php

namespace App\Domain\Ops\Installer;

use App\Domain\Ops\Health\HealthChecker;
use App\Domain\Ops\Security\Audit;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

final class LaravelAppRunner implements AppRunner
{
    private ?Application $app = null;

    /** @param Application|null $app aplicație deja pornită (teste); altfel se pornește din bootstrap/app.php la prima folosire */
    public function __construct(private readonly string $basePath, ?Application $app = null, private readonly ?string $publicPath = null)
    {
        $this->app = $app;
    }

    private function boot(): Application
    {
        if ($this->app === null) {
            foreach (glob($this->basePath.'/bootstrap/cache/*.php') ?: [] as $cached) {
                @unlink($cached); // nu pornim cu un config vechi din cache
            }
            /** @var Application $app */
            $app = require $this->basePath.'/bootstrap/app.php';
            if ($this->publicPath) {
                $app->usePublicPath($this->publicPath);
            }
            $app->make(Kernel::class)->bootstrap();
            $this->app = $app;
        }

        return $this->app;
    }

    public function artisan(string $command, array $parameters = []): string
    {
        $this->boot();
        $code = Artisan::call($command, $parameters);
        $output = Artisan::output();
        if ($code !== 0) {
            throw new \RuntimeException("Comanda „{$command}” a eșuat (cod {$code}): ".mb_substr(trim($output), -600));
        }

        return $output;
    }

    public function countUsers(): int
    {
        $this->boot();

        return User::query()->count();
    }

    public function createAdmin(string $name, string $email, string $password): void
    {
        $this->boot();
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => mb_strtolower($email),
            'password' => $password, // cast „hashed”
            'role' => Role::Superadmin->value,
            'is_active' => true,
            'locale' => 'ro',
            'must_reset_password' => false,
            'email_verified_at' => now(),
        ])->save();
    }

    public function sendTestMail(string $to): void
    {
        $this->boot();
        Mail::raw("Acesta este un mesaj de test trimis de installerul PODREG.\nDacă îl primești, setările SMTP sunt corecte.", function ($m) use ($to): void {
            $m->to($to)->subject('PODREG — test SMTP');
        });
    }

    public function lastCronRun(): ?int
    {
        $this->boot();

        return HealthChecker::lastCronRun();
    }

    public function audit(string $action, array $data = []): void
    {
        $this->boot();
        Audit::log($action, null, null, $data);
    }
}
