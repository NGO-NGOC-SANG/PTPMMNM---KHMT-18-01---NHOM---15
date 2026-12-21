@echo off
rem Tim php.exe va python.exe (dung chung cho cac file .bat khac)
set "PHP="
where php >nul 2>nul && set "PHP=php"
if not defined PHP if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if not defined PHP if exist "D:\xampp\php\php.exe" set "PHP=D:\xampp\php\php.exe"
set "PY="
if exist "%USERPROFILE%\anaconda3\python.exe" set "PY=%USERPROFILE%\anaconda3\python.exe"
rem Anaconda can cac thu muc DLL trong PATH, neu khong numpy/sklearn co the loi khi import
if defined PY set "PATH=%USERPROFILE%\anaconda3;%USERPROFILE%\anaconda3\Library\bin;%USERPROFILE%\anaconda3\Scripts;%PATH%"
if not defined PY where python >nul 2>nul && set "PY=python"
