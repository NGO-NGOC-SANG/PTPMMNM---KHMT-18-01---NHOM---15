@echo off
rem Bat dau demo: kiem tra moi truong, tao CSDL, bat Python + web, chay test, ghi log vao thu muc logs
cd /d "%~dp0"
call find_tools.bat
if not exist logs mkdir logs
call check_env.bat nopause > logs\check_env.txt 2>&1
if not defined PHP (echo Khong tim thay PHP & pause & exit /b 1)
"%PHP%" setup_db.php > logs\setup_db.txt 2>&1
start "Python du bao - dung tat" cmd /k ""%PY%" python\app.py"
timeout /t 4 /nobreak >nul
start "Web PHP - dung tat" cmd /k ""%PHP%" -d memory_limit=1024M -d max_execution_time=0 -d upload_max_filesize=100M -d post_max_size=100M -S localhost:8000 -t public"
timeout /t 2 /nobreak >nul
"%PHP%" tests\demo_case_test.php > logs\test.txt 2>&1
"%PHP%" tests\auth_test.php > logs\test_auth.txt 2>&1
cd python
"%PY%" test_model.py > ..\logs\test_python.txt 2>&1
cd ..
echo done > logs\finished.txt
start "" http://localhost:8000
