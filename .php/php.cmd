@echo off
REM Wrapper to run the project's PHP 8.4 with its dedicated php.ini.
REM Usage: .php\php.cmd <args...>   e.g. .php\php.cmd backend/artisan serve
setlocal
set PHP_EXE=C:\php\php-8.4.24\php.exe
set PHP_INI=%~dp0php.ini
"%PHP_EXE%" -c "%PHP_INI%" %*
