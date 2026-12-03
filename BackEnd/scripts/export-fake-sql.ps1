param(
    [string]$HostName = '127.0.0.1',
    [string]$ExportDatabase = 'rvm_db_test_fake_export',
    [string]$ImportDatabase = 'rvm_db_test_fake_import',
    [string]$OutputPath = (Join-Path $PSScriptRoot '..\..\database\rvm_db.sql')
)

function Invoke-FakeSqlRuntime {
    param($HostName, $ExportDatabase, $ImportDatabase, $OutputPath)

    $runtime = Join-Path $PSScriptRoot 'export-fake-sql.php'
    $result = & php $runtime $HostName $ExportDatabase $ImportDatabase $OutputPath 2>&1
    if ($LASTEXITCODE -ne 0) {
        throw ($result -join "`n")
    }
    $result
}

function Invoke-FakeSqlExport {
    param(
        [string]$HostName = '127.0.0.1',
        [string]$ExportDatabase = 'rvm_db_test_fake_export',
        [string]$ImportDatabase = 'rvm_db_test_fake_import',
        [string]$OutputPath = (Join-Path $PSScriptRoot '..\..\database\rvm_db.sql')
    )

    if ($ExportDatabase -ceq $ImportDatabase) {
        throw 'Export and import databases must be distinct.'
    }
    if ($HostName -cne '127.0.0.1' -or
        $ExportDatabase -cne 'rvm_db_test_fake_export' -or
        $ImportDatabase -cne 'rvm_db_test_fake_import') {
        throw 'Unsafe host/database: only 127.0.0.1 and the exact fake export/import pair are allowed.'
    }
    Invoke-FakeSqlRuntime $HostName $ExportDatabase $ImportDatabase $OutputPath
}

if ($MyInvocation.InvocationName -ne '.') {
    Invoke-FakeSqlExport @PSBoundParameters
}
