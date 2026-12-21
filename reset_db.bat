@echo off
rem Xoa sach du lieu de demo lai tu dau
cd /d "%~dp0"
call find_tools.bat
"%PHP%" setup_db.php --reset > logs\reset.txt 2>&1
if exist data\uploads\*.csv del /q data\uploads\*.csv
