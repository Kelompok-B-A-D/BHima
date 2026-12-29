<?php

namespace App\Providers;

use App\Contracts\AnalysisProvider;
use App\Services\Analysis\DeepSeekProvider;
use App\Services\Analysis\MockProvider;
use App\Services\Analysis\QuotaAwareProvider;
use App\Services\LlmQuotaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    private const SKIP_DB_COMMANDS = [
        'config:cache',
        'config:clear',
        'route:cache',
        'route:clear',
        'view:cache',
        'view:clear',
        'event:cache',
        'event:clear',
        'optimize',
        'optimize:clear',
        'package:discover',
        'key:generate',
        'vendor:publish',
    ];

    private static bool $bootstrappingSqlite = false;

    public function register(): void
    {
        $this->app->bind(AnalysisProvider::class, function ($app) {
            $provider = strtolower(trim((string) config('legal_analysis.provider', 'mock')));

            if ($provider === 'deepseek') {
                return new QuotaAwareProvider(
                    $app->make(DeepSeekProvider::class),
                    $app->make(LlmQuotaService::class),
                );
            }

            return $app->make(MockProvider::class);
        });
    }

    public function boot(): void
    {
        if (
            $this->app->environment('production') ||
            str_starts_with((string) config('app.url'), 'https://') && request()->header('x-forwarded-proto') === 'https'
        ) {
            URL::forceScheme('https');
        }

        $this->configureResilientDatabase();
    }

    private function configureResilientDatabase(): void
    {
        $consoleCommand = $this->runningConsoleCommand();
        if ($this->shouldBypassResilientDatabase($consoleCommand)) {
            return;
        }

        $sqlitePath = $this->resolveWritableSqlitePath();
        $this->applySqliteConfiguration($sqlitePath);

        if (! $this->isMigrationOrDbCommand($consoleCommand)) {
            $this->ensureSqliteDatabaseInitialized($sqlitePath);
        }
    }

    private function shouldBypassResilientDatabase(?string $consoleCommand): bool
    {
        if (self::$bootstrappingSqlite || $this->app->environment('testing') || $this->app->runningUnitTests()) {
            return true;
        }

        if (in_array($consoleCommand, self::SKIP_DB_COMMANDS, true)) {
            return true;
        }

        return ! $this->shouldUseSqliteFallback((string) config('database.default', 'sqlite'));
    }

    private function shouldUseSqliteFallback(string $defaultConnection): bool
    {
        if (in_array($defaultConnection, ['mysql', 'mariadb'], true)) {
            return ! $this->isMysqlConnectionReachable($defaultConnection);
        }

        return $defaultConnection === 'sqlite';
    }

    private function applySqliteConfiguration(string $sqlitePath): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => $sqlitePath,
            'session.connection' => 'sqlite',
            'cache.stores.database.connection' => 'sqlite',
            'cache.stores.database.lock_connection' => 'sqlite',
            'queue.connections.database.connection' => 'sqlite',
            'queue.batching.database' => 'sqlite',
            'queue.failed.database' => 'sqlite',
        ]);

        DB::purge('mysql');
        DB::purge('mariadb');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
    }

    private function isMigrationOrDbCommand(?string $consoleCommand): bool
    {
        return $consoleCommand !== null
            && (str_starts_with($consoleCommand, 'migrate') || str_starts_with($consoleCommand, 'db:'));
    }

    private function isMysqlConnectionReachable(string $connection): bool
    {
        $host = trim((string) config("database.connections.{$connection}.host", '127.0.0.1'));
        $port = (int) config("database.connections.{$connection}.port", 3306);
        $database = (string) config("database.connections.{$connection}.database", '');
        $flagFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bhima_mysql_down_'.md5("{$host}:{$port}:{$database}").'.flag';

        if ($host === '' || $this->isMysqlDownCached($flagFile)) {
            return false;
        }

        $reachable = $this->canOpenMysqlSocket($host, $port) && $this->canConnectPdo($connection);
        if ($reachable) {
            if (is_file($flagFile)) {
                @unlink($flagFile);
            }
        } else {
            @file_put_contents($flagFile, (string) time());
        }

        return $reachable;
    }

    private function isMysqlDownCached(string $flagFile): bool
    {
        return is_file($flagFile) && (time() - (int) @filemtime($flagFile)) < 60;
    }

    private function canOpenMysqlSocket(string $host, int $port): bool
    {
        $socket = @fsockopen($host, $port > 0 ? $port : 3306, $errno, $errstr, 0.75);
        if (! is_resource($socket)) {
            return false;
        }

        @fclose($socket);

        return true;
    }

    private function canConnectPdo(string $connection): bool
    {
        try {
            DB::connection($connection)->getPdo();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function resolveWritableSqlitePath(): string
    {
        $configured = (string) config('database.connections.sqlite.database', '');
        $candidates = $this->isConfiguredSqliteFile($configured) ? [$configured] : [];
        $candidates[] = database_path('database.sqlite');
        $candidates[] = storage_path('framework/database.sqlite');
        $candidates[] = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bhima_fallback.sqlite';

        foreach (array_unique($candidates) as $candidate) {
            if ($this->ensureWritableSqliteCandidate($candidate)) {
                return $candidate;
            }
        }

        return database_path('database.sqlite');
    }

    private function isConfiguredSqliteFile(string $path): bool
    {
        return $path !== ''
            && $path !== ':memory:'
            && (str_ends_with($path, '.sqlite') || str_ends_with($path, '.db'));
    }

    private function ensureWritableSqliteCandidate(string $candidate): bool
    {
        if (is_file($candidate) && is_writable($candidate)) {
            return true;
        }

        $dir = dirname($candidate);
        if (! is_dir($dir) || ! is_writable($dir)) {
            return false;
        }

        if (! is_file($candidate)) {
            @touch($candidate);
        }

        return is_file($candidate) && is_writable($candidate);
    }

    private function ensureSqliteDatabaseInitialized(string $sqlitePath): void
    {
        $hash = md5($sqlitePath);
        $markerFile = sys_get_temp_dir().DIRECTORY_SEPARATOR."bhima_sqlite_{$hash}.initialized";

        if ($this->isSqliteInitialized($sqlitePath, $markerFile)) {
            return;
        }

        $lockHandle = $this->acquireSqliteLock($hash);
        self::$bootstrappingSqlite = true;

        try {
            if (! is_file($sqlitePath)) {
                @touch($sqlitePath);
            }

            $this->migrateSqliteIfNeeded();
            $this->seedSqliteIfEmpty();
            @file_put_contents($markerFile, (string) time());
        } catch (\Throwable $e) {
            report($e);
        } finally {
            self::$bootstrappingSqlite = false;
            $this->releaseSqliteLock($lockHandle);
        }
    }

    private function isSqliteInitialized(string $sqlitePath, string $markerFile): bool
    {
        return is_file($markerFile) && is_file($sqlitePath) && (int) @filesize($sqlitePath) > 32768;
    }

    /**
     * @return resource|false
     */
    private function acquireSqliteLock(string $hash)
    {
        $lockFile = sys_get_temp_dir().DIRECTORY_SEPARATOR."bhima_sqlite_{$hash}.lock";
        $lockHandle = @fopen($lockFile, 'c');
        if (is_resource($lockHandle)) {
            @flock($lockHandle, LOCK_EX);
        }

        return $lockHandle;
    }

    /**
     * @param  resource|false  $lockHandle
     */
    private function releaseSqliteLock($lockHandle): void
    {
        if (is_resource($lockHandle)) {
            @flock($lockHandle, LOCK_UN);
            @fclose($lockHandle);
        }
    }

    private function migrateSqliteIfNeeded(): void
    {
        $schema = Schema::connection('sqlite');
        $hasTables = $schema->hasTable('sessions')
            && $schema->hasTable('dashboard_records')
            && $schema->hasTable('knowledge_chunks')
            && $schema->hasTable('llm_daily_usage')
            && $schema->hasTable('announcements');

        if ($hasTables) {
            return;
        }

        $migrator = $this->app->make('migrator');
        $migrator->usingConnection('sqlite', function () use ($migrator) {
            if (! $migrator->repositoryExists()) {
                $migrator->getRepository()->createRepository();
            }

            $migrator->run([database_path('migrations')]);
        });
    }

    private function seedSqliteIfEmpty(): void
    {
        $recordCount = DB::connection('sqlite')->table('dashboard_records')->count();
        $userCount = DB::connection('sqlite')->table('users')->count();

        if ($recordCount === 0 || $userCount === 0) {
            $seeder = $this->app->make(DatabaseSeeder::class);
            $seeder->setContainer($this->app);
            $seeder->run();
        }
    }

    private function runningConsoleCommand(): ?string
    {
        if (! $this->app->runningInConsole()) {
            return null;
        }

        $argv = $_SERVER['argv'] ?? [];

        return isset($argv[1]) && is_string($argv[1]) ? trim($argv[1]) : null;
    }
}
