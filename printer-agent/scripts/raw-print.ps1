param(
    [Parameter(Mandatory = $true)][string]$PrinterName,
    [Parameter(Mandatory = $true)][string]$File
)

# Ham (RAW) EPL2 baytlarını Windows yazdırma kuyruğuna gönderir.
# Sürücü içeriği yorumlamaz; baytlar yazıcıya olduğu gibi iletilir.

Add-Type -TypeDefinition @"
using System;
using System.Runtime.InteropServices;

public static class RawPrinterHelper
{
    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
    public class DOCINFOA
    {
        [MarshalAs(UnmanagedType.LPWStr)] public string pDocName;
        [MarshalAs(UnmanagedType.LPWStr)] public string pOutputFile;
        [MarshalAs(UnmanagedType.LPWStr)] public string pDataType;
    }

    [DllImport("winspool.drv", EntryPoint = "OpenPrinterW", SetLastError = true, CharSet = CharSet.Unicode)]
    public static extern bool OpenPrinter(string src, out IntPtr hPrinter, IntPtr pd);

    [DllImport("winspool.drv", EntryPoint = "ClosePrinter", SetLastError = true)]
    public static extern bool ClosePrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "StartDocPrinterW", SetLastError = true, CharSet = CharSet.Unicode)]
    public static extern bool StartDocPrinter(IntPtr hPrinter, int level, DOCINFOA di);

    [DllImport("winspool.drv", EntryPoint = "EndDocPrinter", SetLastError = true)]
    public static extern bool EndDocPrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "StartPagePrinter", SetLastError = true)]
    public static extern bool StartPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "EndPagePrinter", SetLastError = true)]
    public static extern bool EndPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "WritePrinter", SetLastError = true)]
    public static extern bool WritePrinter(IntPtr hPrinter, IntPtr pBytes, int dwCount, out int dwWritten);
}
"@

$bytes = [System.IO.File]::ReadAllBytes($File)
$hPrinter = [IntPtr]::Zero

if (-not [RawPrinterHelper]::OpenPrinter($PrinterName, [ref]$hPrinter, [IntPtr]::Zero)) {
    throw "Yazıcı açılamadı: $PrinterName (hata $([Runtime.InteropServices.Marshal]::GetLastWin32Error()))"
}

try {
    $docInfo = New-Object RawPrinterHelper+DOCINFOA
    $docInfo.pDocName = 'LittClinic Etiket'
    $docInfo.pDataType = 'RAW'

    if (-not [RawPrinterHelper]::StartDocPrinter($hPrinter, 1, $docInfo)) {
        throw "Baskı işi başlatılamadı (hata $([Runtime.InteropServices.Marshal]::GetLastWin32Error()))"
    }

    try {
        if (-not [RawPrinterHelper]::StartPagePrinter($hPrinter)) {
            throw "Sayfa başlatılamadı (hata $([Runtime.InteropServices.Marshal]::GetLastWin32Error()))"
        }

        $buffer = [Runtime.InteropServices.Marshal]::AllocHGlobal($bytes.Length)

        try {
            [Runtime.InteropServices.Marshal]::Copy($bytes, 0, $buffer, $bytes.Length)
            $written = 0

            if (-not [RawPrinterHelper]::WritePrinter($hPrinter, $buffer, $bytes.Length, [ref]$written)) {
                throw "Yazıcıya yazılamadı (hata $([Runtime.InteropServices.Marshal]::GetLastWin32Error()))"
            }

            if ($written -ne $bytes.Length) {
                throw "Eksik yazıldı: $written / $($bytes.Length) bayt"
            }
        }
        finally {
            [Runtime.InteropServices.Marshal]::FreeHGlobal($buffer)
        }

        [RawPrinterHelper]::EndPagePrinter($hPrinter) | Out-Null
    }
    finally {
        [RawPrinterHelper]::EndDocPrinter($hPrinter) | Out-Null
    }
}
finally {
    [RawPrinterHelper]::ClosePrinter($hPrinter) | Out-Null
}

Write-Output "OK: $($bytes.Length) bayt -> $PrinterName"
exit 0
