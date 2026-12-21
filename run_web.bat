@echo off
cd /d "%~dp0"
call find_tools.bat
if not defined PHP (echo Khong tim thay PHP. Cai XAMPP truoc. & pause & exit /b 1)
echo Web: http://localhost:8000   (Ctrl+C de dung)
start "" http://localhost:8000
"%PHP%" -d memory_limit=1024M -d max_execution_time=0 -d upload_max_filesize=100M -d post_max_size=100M -S localhost:8000 -t public
pause
