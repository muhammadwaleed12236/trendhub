@echo off
title TrendHub POS Client Setup (Thermal Auto-Print)
echo ============================================================
echo   TrendHub POS - One-Click Client PC Setup
echo ============================================================
echo.

powershell -NoProfile -ExecutionPolicy Bypass -Command ^
"$repo = '%~dp0'.TrimEnd('\'); ^
 $desktop = [Environment]::GetFolderPath('Desktop'); ^
 $chromePaths = @( ^
   'C:\Program Files\Google\Chrome\Application\chrome.exe', ^
   'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe', ^
   \"$env:LOCALAPPDATA\Google\Chrome\Application\chrome.exe\" ^
 ); ^
 $chrome = $chromePaths | Where-Object { Test-Path $_ } | Select-Object -First 1; ^
 if ($chrome) { ^
   $sh = New-Object -ComObject WScript.Shell; ^
   $lnk = $sh.CreateShortcut(\"$desktop\TrendHub POS (Auto Print).lnk\"); ^
   $lnk.TargetPath = $chrome; ^
   $lnk.Arguments = '--user-data-dir=\"' + $env:LOCALAPPDATA + '\TrendHubPOSChrome\" --kiosk-printing --no-first-run http://127.0.0.1:8000'; ^
   $lnk.IconLocation = \"$chrome,0\"; ^
   $lnk.Description = 'TrendHub POS with Silent 1-Click Thermal Receipt Printing'; ^
   $lnk.Save(); ^
   Write-Host '[OK] Desktop shortcut created: TrendHub POS (Auto Print).lnk' -ForegroundColor Green; ^
 } else { ^
   Write-Host '[WARN] Google Chrome not found in standard folders.' -ForegroundColor Yellow; ^
 } ^
 powercfg /SETACVALUEINDEX SCHEME_CURRENT 2a737441-1930-4402-8d77-b2bebba308a3 48e6b7a6-50f5-4782-a5d4-53bb8f07e226 0 2>$null; ^
 powercfg /SETDCVALUEINDEX SCHEME_CURRENT 2a737441-1930-4402-8d77-b2bebba308a3 48e6b7a6-50f5-4782-a5d4-53bb8f07e226 0 2>$null; ^
 powercfg /SETACTIVE SCHEME_CURRENT 2>$null; ^
 Write-Host '[OK] USB Selective Suspend disabled (AC & Battery).' -ForegroundColor Green; ^
 $bc = Get-CimInstance Win32_Printer | Where-Object { $_.Name -match 'Black Copper' -and $_.PortName -match 'USB' } | Select-Object -First 1; ^
 if ($bc) { ^
   (Get-CimInstance Win32_Printer -Filter \"Name='$($bc.Name)'\") | Invoke-CimMethod -MethodName SetDefaultPrinter | Out-Null; ^
   try { ^
     $cfg = Get-PrintConfiguration -PrinterName $bc.Name; ^
     $xml = $cfg.PrintTicketXML -replace 'ns0000:ZIJIPAPER210','ns0000:ZIJIPAPER420' -replace '209957','3275974' -replace 'ns0000:ZIJIPAPER297','ns0000:ZIJIPAPER420' -replace '297042','3275974'; ^
     Set-PrintConfiguration -PrinterName $bc.Name -PrintTicketXml $xml; ^
   } catch {} ^
   Write-Host \"[OK] Thermal printer configured & set as Default: $($bc.Name) ($($bc.PortName))\" -ForegroundColor Green; ^
 } else { ^
   Write-Host '[INFO] Plug in Black Copper USB printer first, then set it as Default Printer.' -ForegroundColor Yellow; ^
 }"

echo.
echo Copying SOFTWARE.bat to Desktop...
(
echo @echo off
echo title TrendHub POS Server
echo cd /d "%~dp0"
echo tasklist /FI "IMAGENAME eq mysqld.exe" 2^>NUL ^| find /I /N "mysqld.exe"^>NUL
echo if "%%ERRORLEVEL%%"=="1" ^(
echo     start "" /B "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
echo     timeout /t 3 /nobreak ^>nul
echo ^)
echo set "CHROME_EXE="
echo if exist "C:\Program Files (x86)\Google\Chrome\Application\chrome.exe" set "CHROME_EXE=C:\Program Files (x86)\Google\Chrome\Application\chrome.exe"
echo if not defined CHROME_EXE if exist "C:\Program Files\Google\Chrome\Application\chrome.exe" set "CHROME_EXE=C:\Program Files\Google\Chrome\Application\chrome.exe"
echo netstat -ano ^| findstr ":8000 " ^| findstr "LISTENING" ^>NUL
echo if "%%ERRORLEVEL%%"=="0" ^(
echo     if defined CHROME_EXE ^(start "" "%%CHROME_EXE%%" --user-data-dir="%%LOCALAPPDATA%%\TrendHubPOSChrome" --kiosk-printing --no-first-run http://127.0.0.1:8000^) else ^(start "" http://127.0.0.1:8000^)
echo     exit /b 0
echo ^)
echo if defined CHROME_EXE ^(
echo     start "" /B cmd /c "timeout /t 2 /nobreak >nul && start "" "%%CHROME_EXE%%" --user-data-dir="%%LOCALAPPDATA%%\TrendHubPOSChrome" --kiosk-printing --no-first-run http://127.0.0.1:8000"
echo ^) else ^(
echo     start "" /B cmd /c "timeout /t 2 /nobreak >nul && start "" http://127.0.0.1:8000"
echo ^)
echo "C:\xampp\php\php.exe" artisan serve --host=127.0.0.1 --port=8000
echo pause
) > "%USERPROFILE%\Desktop\SOFTWARE.bat"

echo [OK] Desktop SOFTWARE.bat updated!
echo.
echo Setup complete! Always open POS via "TrendHub POS (Auto Print)" or "SOFTWARE.bat".
pause
