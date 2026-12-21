@echo off
cd /d "%~dp0"
call find_tools.bat
echo ===== Test Python =====
cd python
"%PY%" test_model.py
cd ..
echo.
echo ===== Test ca demo 800 qua PHP - Python (can run_python.bat dang chay) =====
"%PHP%" tests\demo_case_test.php
echo.
echo ===== Test tai khoan dang nhap =====
"%PHP%" tests\auth_test.php
pause
