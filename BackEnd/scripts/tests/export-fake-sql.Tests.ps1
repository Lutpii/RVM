$script:Exporter = Join-Path $PSScriptRoot '..\export-fake-sql.ps1'

Describe 'export-fake-sql safety and round trip' {
    BeforeEach {
        . $script:Exporter
    }

    It 'rejects_unsafe_host_database_before_ddl' {
        Mock Invoke-FakeSqlRuntime { throw 'Runtime must not start' }
        { Invoke-FakeSqlExport -HostName 'localhost' } | Should Throw 'Unsafe'
        { Invoke-FakeSqlExport -ExportDatabase 'rvm_db' } | Should Throw 'Unsafe'
        { Invoke-FakeSqlExport -ImportDatabase 'rvm_db_test_demo_codex' } | Should Throw 'Unsafe'
        Assert-MockCalled Invoke-FakeSqlRuntime -Times 0 -Exactly
    }

    It 'rejects_same_export_import_db' {
        Mock Invoke-FakeSqlRuntime { throw 'Runtime must not start' }
        { Invoke-FakeSqlExport -ImportDatabase 'rvm_db_test_fake_export' } | Should Throw 'distinct'
        Assert-MockCalled Invoke-FakeSqlRuntime -Times 0 -Exactly
    }

    It 'rejects_resolved_child_config_before_ddl' {
        $previous = $env:DATABASE_URL
        try {
            $env:DATABASE_URL = 'mysql://root@127.0.0.1/rvm_db_test_demo_codex'
            { Invoke-FakeSqlExport -OutputPath (Join-Path $TestDrive 'unsafe.sql') } | Should Throw 'runtime configuration'
            Test-Path (Join-Path $TestDrive 'unsafe.sql') | Should Be $false
        } finally {
            $env:DATABASE_URL = $previous
        }
    }

    It 'dump_import_matches_source' {
        $output = Join-Path $TestDrive 'fake.sql'
        $result = Invoke-FakeSqlExport -OutputPath $output | ConvertFrom-Json
        $result.schema_matches | Should Be $true
        $result.rows_match | Should Be $true
        $result.login_verified | Should Be 4
        $result.scratch_databases_dropped | Should Be $true
        $result.counts.users | Should Be 4
        $result.counts.rvm_machines | Should Be 4
        $result.counts.reward_items | Should Be 2
        $result.counts.personal_access_tokens | Should Be 0
        $result.inspection.fields_checked | Should BeGreaterThan 0
        $result.inspection.fixture_password_hashes_checked | Should Be 4
        $sql = Get-Content $output -Raw
        $sql | Should Not Match '@gmail|@rvm\.com|onrender|tidbcloud'
        $sql | Should Match 'CREATE TABLE `migrations`'
        $sql | Should Match 'admin@example\.test'
        $sql | Should Not Match '(?im)^DROP|^CREATE DATABASE|^USE '
        foreach ($database in @('rvm_db_test_fake_export', 'rvm_db_test_fake_import')) {
            & php (Join-Path $PSScriptRoot 'scratch-database.php') absent $database 'pester-absence-check' | Should Be 'ok'
            $LASTEXITCODE | Should Be 0
        }
    }

    It 'refuses_pre_existing_export_or_import_database_without_modifying_it' {
        $helper = Join-Path $PSScriptRoot 'scratch-database.php'
        foreach ($database in @('rvm_db_test_fake_export', 'rvm_db_test_fake_import')) {
            $nonce = 'pester-existing-database'
            & php $helper create $database $nonce | Should Be 'ok'
            $LASTEXITCODE | Should Be 0
            try {
                { Invoke-FakeSqlExport -OutputPath (Join-Path $TestDrive 'existing.sql') } | Should Throw 'pre-existing'
                & php $helper probe $database $nonce | Should Be 'ok'
                $LASTEXITCODE | Should Be 0
                Test-Path (Join-Path $TestDrive 'existing.sql') | Should Be $false
            } finally {
                & php $helper drop $database $nonce | Should Be 'ok'
                $LASTEXITCODE | Should Be 0
            }
        }
    }

    It 'rejects_a_resolved_socket_override_before_ddl' {
        $previous = $env:DB_SOCKET
        try {
            $env:DB_SOCKET = 'unsafe-socket'
            { Invoke-FakeSqlExport -OutputPath (Join-Path $TestDrive 'socket.sql') } | Should Throw 'runtime configuration'
        } finally {
            $env:DB_SOCKET = $previous
        }
    }

    It 'rejects_unsafe_cached_child_configuration_before_provider_boot' {
        $cachedConfig = Join-Path $TestDrive 'unsafe-config.php'
        @'
<?php return [
    'app' => ['env' => 'testing', 'providers' => []],
    'database' => ['default' => 'mysql', 'connections' => ['mysql' => [
        'driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'rvm_db_test_demo_codex',
        'username' => 'root', 'password' => '', 'port' => '3306',
    ]]],
];
'@ | Set-Content -LiteralPath $cachedConfig -Encoding ASCII
        $previous = $env:APP_CONFIG_CACHE
        try {
            # Laravel 10 interprets drive-prefixed cache paths as relative paths on Windows.
            # Use an actual backend-relative path so this test exercises a loaded cache.
            $backend = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
            $env:APP_CONFIG_CACHE = $cachedConfig.Substring($backend.Length + 1)
            { Invoke-FakeSqlExport -OutputPath (Join-Path $TestDrive 'cached.sql') } | Should Throw 'runtime configuration'
            Test-Path (Join-Path $TestDrive 'cached.sql') | Should Be $false
        } finally {
            $env:APP_CONFIG_CACHE = $previous
        }
    }
}
