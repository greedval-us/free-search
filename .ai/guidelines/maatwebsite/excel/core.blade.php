@scoped(['app/**', 'config/excel.php', 'tests/**'])
{!! view()->file(
    \Composer\InstalledVersions::getInstallPath('maatwebsite/excel').'/resources/boost/guidelines/core.blade.php',
    ['assist' => $assist],
)->render() !!}
@endscoped
