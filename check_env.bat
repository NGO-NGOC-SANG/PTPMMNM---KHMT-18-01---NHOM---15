@echo off
cd /d "%~dp0"
call find_tools.bat
echo ===== KIEM TRA MOI TRUONG (de 12) =====
echo.
if defined PHP (
  echo [OK]  PHP: %PHP%
  "%PHP%" -r "echo '      phien ban ', PHP_VERSION, PHP_EOL; foreach (['pdo_mysql','curl','mbstring','pdo_sqlite'] as $e) echo '      ', extension_loaded($e) ? '[OK]  ' : '[THIEU] ', $e, PHP_EOL;"
) else (
  echo [THIEU] PHP - cai XAMPP vao C:\xampp
)
netstat -an | find ":3306" | find "LISTENING" >nul
if errorlevel 1 (echo [THIEU] MySQL chua chay - mo XAMPP Control Panel, bam Start o dong MySQL) else (echo [OK]  MySQL dang chay o cong 3306)
if defined PY (
  echo [OK]  Python: %PY%
  "%PY%" -c "import sys; print('      phien ban', sys.version.split()[0])"
  "%PY%" -c "import flask; print('      [OK]  flask', flask.__version__)" 2>nul || echo       [THIEU] flask - chay: "%PY%" -m pip install flask
  "%PY%" -c "import sklearn; print('      [OK]  scikit-learn', sklearn.__version__)" 2>nul || echo       [THIEU] scikit-learn - chay: "%PY%" -m pip install scikit-learn
) else (
  echo [THIEU] Python - cai Anaconda hoac Python 3.11
)
where git >nul 2>nul && (echo [OK]  Git) || (echo [THIEU] Git - tai tu git-scm.com)
where code >nul 2>nul && (echo [OK]  VS Code) || (echo [?]   Khong thay lenh code - VS Code co the van da cai)
echo.
if not "%1"=="nopause" pause
