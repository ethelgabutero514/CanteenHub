$root = $PSScriptRoot

# 1. Laravel server (reachable from your phone too)
Start-Process powershell -ArgumentList '-NoExit','-Command',"cd '$root'; php artisan serve --host=0.0.0.0 --port=8000"

# 2. Mock GCash gateway
Start-Process powershell -ArgumentList '-NoExit','-Command',"cd '$root'; php -S 127.0.0.1:9000 -t mock-gateway"

# 3. Scheduler (daily import, holiday sync, audit chain check)
Start-Process powershell -ArgumentList '-NoExit','-Command',"cd '$root'; php artisan schedule:work"