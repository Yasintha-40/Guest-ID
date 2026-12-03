@echo off
set "GUEST_ID_PHP=%~dp0..\..\..\php\php.exe"
if not exist "%GUEST_ID_PHP%" (
    echo XAMPP PHP not found at "%GUEST_ID_PHP%". 1>&2
    exit /b 1
)
"%GUEST_ID_PHP%" "%~dp0auto_sync.php"
exit /b %errorlevel%
