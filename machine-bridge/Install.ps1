# Run locally on the Windows computer in the same LAN as the attendance machine.
# Installs a scoped log-upload connector; never opens inbound network ports.
$ErrorActionPreference = 'Stop'
if (-not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Start-Process powershell.exe -Verb RunAs -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -File "{0}"' -f $PSCommandPath) -Wait
    exit
}
try {
    $destination = Join-Path $env:ProgramData 'CemerlangPeopleBridge'
    $sourceConfig = Join-Path $PSScriptRoot 'config.json'
    if (-not (Test-Path $sourceConfig)) { throw 'Unduh config.json dari menu Sistem > Mesin Absensi di HRIS, letakkan di folder yang sama dengan Pasang.cmd, lalu jalankan kembali.' }
    # SYSTEM must never execute a Python runtime from a user-writable profile.
    $candidates = @()
    foreach ($registryRoot in @('HKLM:\SOFTWARE\Python\PythonCore','HKLM:\SOFTWARE\WOW6432Node\Python\PythonCore')) {
        if (Test-Path $registryRoot) {
            foreach ($versionKey in Get-ChildItem $registryRoot) {
                $installKey = Join-Path $versionKey.PSPath 'InstallPath'
                if (Test-Path $installKey) {
                    $entry = Get-ItemProperty $installKey
                    if ($entry.ExecutablePath) { $candidates += $entry.ExecutablePath }
                }
            }
        }
    }
    $pythonPath = $candidates | Where-Object {
        (Test-Path $_) -and ($_.StartsWith($env:ProgramFiles + '\',[StringComparison]::OrdinalIgnoreCase) -or (${env:ProgramFiles(x86)} -and $_.StartsWith(${env:ProgramFiles(x86)} + '\',[StringComparison]::OrdinalIgnoreCase)))
    } | Select-Object -First 1
    if (-not $pythonPath) { throw 'Pasang Python 3.10+ resmi untuk semua pengguna (Install for all users) di Program Files. Runtime dalam profil pengguna tidak digunakan untuk task SYSTEM.' }
    & $pythonPath -c 'import sys; assert sys.version_info >= (3,10), "Python 3.10 atau lebih baru diperlukan"'
    if ($LASTEXITCODE -ne 0) { throw 'Pasang Python 3.10+ dari python.org pada komputer kantor terlebih dahulu.' }
    New-Item -ItemType Directory -Force $destination | Out-Null
    # Restrict config, token, queue, and installation to SYSTEM and Administrators.
    & icacls.exe $destination /inheritance:r /grant:r '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Tidak dapat membatasi akses folder penghubung.' }
    Stop-ScheduledTask -TaskName 'Cemerlang People Bridge' -ErrorAction SilentlyContinue
    Copy-Item (Join-Path $PSScriptRoot 'bridge.py') $destination -Force
    Copy-Item (Join-Path $PSScriptRoot 'requirements.txt') $destination -Force
    Copy-Item (Join-Path $PSScriptRoot 'wheels') $destination -Recurse -Force
    Copy-Item $sourceConfig (Join-Path $destination 'config.json') -Force
    & $pythonPath -m venv (Join-Path $destination 'venv')
    if ($LASTEXITCODE -ne 0) { throw 'Pembuatan lingkungan Python gagal.' }
    $runtimePython = Join-Path $destination 'venv\Scripts\python.exe'
    & $runtimePython -m pip install --disable-pip-version-check --no-index --require-hashes --find-links (Join-Path $destination 'wheels') -r (Join-Path $destination 'requirements.txt')
    if ($LASTEXITCODE -ne 0) { throw 'Pemasangan pustaka gagal. Pastikan folder wheels dan requirements.txt dari paket tersedia dan tidak berubah.' }
    & $runtimePython (Join-Path $destination 'bridge.py') --config (Join-Path $destination 'config.json') --check
    if ($LASTEXITCODE -ne 0) { throw 'Uji pembacaan mesin belum berhasil. Task otomatis belum diaktifkan. Lihat bridge.log di folder pemasangan.' }
    $taskAction = New-ScheduledTaskAction -Execute $runtimePython -Argument ('"{0}" --config "{1}"' -f (Join-Path $destination 'bridge.py'),(Join-Path $destination 'config.json')) -WorkingDirectory $destination
    $trigger = New-ScheduledTaskTrigger -AtStartup
    $principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
    $settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 1)
    Register-ScheduledTask -TaskName 'Cemerlang People Bridge' -Action $taskAction -Trigger $trigger -Principal $principal -Settings $settings -Force | Out-Null
    Start-ScheduledTask -TaskName 'Cemerlang People Bridge'
    Write-Host 'Penghubung dipasang dan dijalankan. Buka HRIS > Sistem > Mesin Absensi untuk memeriksa kiriman terakhir.'
    Write-Host 'Komputer harus menyala, terhubung LAN dan internet. Attendance Solution tidak perlu dibuka.'
    Write-Host 'Simpan config.json sebagai rahasia perusahaan; hapus salinan di Downloads setelah pemasangan berhasil.'
} catch {
    Write-Host ('Pemasangan belum selesai: ' + $_.Exception.Message) -ForegroundColor Red
    Read-Host 'Tekan Enter untuk menutup'
    exit 1
}
Read-Host 'Tekan Enter untuk menutup'
