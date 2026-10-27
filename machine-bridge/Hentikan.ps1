$ErrorActionPreference = 'Stop'
Stop-ScheduledTask -TaskName 'Cemerlang People Bridge'
Unregister-ScheduledTask -TaskName 'Cemerlang People Bridge' -Confirm:$false
Write-Host 'Pengambilan otomatis dihentikan. Konfigurasi, antrean dan log tetap disimpan di ProgramData\CemerlangPeopleBridge.'
