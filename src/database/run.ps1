param(
    [string]$PsqlPath = 'psql',
    [string]$Database = 'restaurant_lab8',
    [string]$Username = 'postgres',
    [string]$Server = 'localhost',
    [int]$Port = 5432
)
# База должна быть заранее создана. Пароль вводится по запросу PostgreSQL.
$entry = Join-Path $PSScriptRoot 'run_all.sql'
& $PsqlPath -X -h $Server -p $Port -U $Username -d $Database -v ON_ERROR_STOP=1 -f $entry
if ($LASTEXITCODE -ne 0) {
    throw "Скрипты остановлены с кодом $LASTEXITCODE. Исправьте указанную ошибку."
}
