param(
    [Parameter(Mandatory = $false)][string]$PortName = 'USB001',
    [Parameter(Mandatory = $false)][string]$DevicePath = '',
    [Parameter(Mandatory = $true)][string]$InputFile
)

# Ham (RAW) EPL2 baytlarını Windows spooler'ını tamamen atlayarak doğrudan
# USB yazıcı cihazına yazar. Bazı Zebra sürücüleri RAW işi kuyruktan düşürüp
# yazıcıya iletmediğinde bu yol güvenilir çalışır.

Add-Type -TypeDefinition @"
using System;
using System.Runtime.InteropServices;
using Microsoft.Win32.SafeHandles;

public static class UsbRawPrinter
{
    [DllImport("kernel32.dll", SetLastError = true, CharSet = CharSet.Unicode)]
    public static extern SafeFileHandle CreateFile(
        string lpFileName,
        uint dwDesiredAccess,
        uint dwShareMode,
        IntPtr lpSecurityAttributes,
        uint dwCreationDisposition,
        uint dwFlagsAndAttributes,
        IntPtr hTemplateFile);

    [DllImport("kernel32.dll", SetLastError = true)]
    public static extern bool WriteFile(
        SafeFileHandle hFile,
        byte[] lpBuffer,
        uint nNumberOfBytesToWrite,
        out uint lpNumberOfBytesWritten,
        IntPtr lpOverlapped);
}
"@

if ([string]::IsNullOrWhiteSpace($DevicePath)) {
    $registryPath = "HKLM:\SYSTEM\CurrentControlSet\Control\Print\Monitors\USB Monitor\Ports\$PortName"
    $port = Get-ItemProperty -Path $registryPath -ErrorAction SilentlyContinue

    if (-not $port -or [string]::IsNullOrWhiteSpace($port.'Device Path')) {
        throw "USB port bulunamadı veya cihaz yolu yok: $PortName"
    }

    $DevicePath = $port.'Device Path'
}

$bytes = [System.IO.File]::ReadAllBytes($InputFile)

if ($bytes.Length -eq 0) {
    throw "Gönderilecek veri boş: $InputFile"
}

# GENERIC_WRITE = 0x40000000, FILE_SHARE_READ|WRITE = 3,
# OPEN_EXISTING = 3, FILE_ATTRIBUTE_NORMAL = 0x80
$handle = [UsbRawPrinter]::CreateFile(
    $DevicePath,
    0x40000000,
    3,
    [IntPtr]::Zero,
    3,
    0x80,
    [IntPtr]::Zero)

if ($handle.IsInvalid) {
    $errorCode = [Runtime.InteropServices.Marshal]::GetLastWin32Error()
    throw "USB yazıcı açılamadı: $DevicePath (hata $errorCode)"
}

try {
    $written = 0
    $ok = [UsbRawPrinter]::WriteFile(
        $handle,
        $bytes,
        [uint32]$bytes.Length,
        [ref]$written,
        [IntPtr]::Zero)

    if (-not $ok) {
        $errorCode = [Runtime.InteropServices.Marshal]::GetLastWin32Error()
        throw "USB yazıcıya yazılamadı (hata $errorCode)"
    }

    if ($written -ne $bytes.Length) {
        throw "Eksik yazıldı: $written / $($bytes.Length) bayt"
    }
}
finally {
    $handle.Close()
}

Write-Output "OK: $($bytes.Length) bayt -> $DevicePath"
exit 0
