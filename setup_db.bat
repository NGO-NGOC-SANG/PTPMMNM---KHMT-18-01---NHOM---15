@echo off
cd /d "%~dp0"
call find_tools.bat
if not defined PHP (echo Khong tim thay PHP. Cai XAMPP truoc. & pause & exit /b 1)
"%PHP%" setup_db.php %*
pause
