@echo off
cd /d "%~dp0python"
call ..\find_tools.bat
if not defined PY (echo Khong tim thay Python. & pause & exit /b 1)
echo Dich vu du bao: http://127.0.0.1:5000/health   (Ctrl+C de dung)
"%PY%" app.py
pause
