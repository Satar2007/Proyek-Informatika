$ErrorActionPreference = 'Stop'
& python.exe (Join-Path $PSScriptRoot 'setup.py') native
if ($LASTEXITCODE -ne 0) { throw 'Fresh installation did not complete. See documentation.' }
