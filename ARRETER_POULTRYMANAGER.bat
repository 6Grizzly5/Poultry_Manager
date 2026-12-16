@echo off
setlocal EnableExtensions
title PoultryManager - Arret
echo Arret de PoultryManager...
for %%P in (5173 8000 8001) do (
  for /f "tokens=5" %%I in ('netstat -ano ^| findstr /R /C:":%%P .*LISTENING"') do taskkill /PID %%I /T /F >nul 2>&1
)
taskkill /FI "WINDOWTITLE eq PoultryManager - *" /T /F >nul 2>&1
echo Termine : Django, Laravel, la file d'attente et le front sont arretes.
timeout /t 3 >nul
