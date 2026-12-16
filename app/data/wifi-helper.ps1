# GymSathi automatic attendance, for __NAME__
# Keep this window open on the front-desk computer. It looks at which phones are on the gym's Wi-Fi
# once a minute and tells GymSathi. Only a one-way code of each phone is sent, never the phone's address.
# Close the window to stop it.

$ErrorActionPreference = 'Continue'
$Url = '__URL__'
$Port = 8765
$Every = 60

function Get-Code([string]$mac) {
    $sha = [System.Security.Cryptography.SHA256]::Create()
    $bytes = $sha.ComputeHash([System.Text.Encoding]::UTF8.GetBytes($Url + '|' + $mac.ToLower().Replace('-', ':')))
    return -join ($bytes | ForEach-Object { $_.ToString('x2') })
}

function Get-MyAddress {
    $route = Get-NetRoute -DestinationPrefix '0.0.0.0/0' -ErrorAction SilentlyContinue | Sort-Object RouteMetric | Select-Object -First 1
    if ($route) {
        $ip = Get-NetIPAddress -InterfaceIndex $route.InterfaceIndex -AddressFamily IPv4 -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($ip) { return $ip.IPAddress }
    }
    return $null
}

function Get-Phones {
    # Wake every address on the network, then read which ones answered
    $me = Get-MyAddress
    if (-not $me) { return @() }
    $base = $me.Substring(0, $me.LastIndexOf('.') + 1)
    $tasks = @()
    foreach ($n in 1..254) {
        $p = New-Object System.Net.NetworkInformation.Ping
        $tasks += $p.SendPingAsync($base + $n, 400)
    }
    try { [System.Threading.Tasks.Task]::WaitAll($tasks) } catch { }
    $macs = @{}
    Get-NetNeighbor -AddressFamily IPv4 -ErrorAction SilentlyContinue | Where-Object {
        $_.IPAddress.StartsWith($base) -and $_.LinkLayerAddress -and $_.LinkLayerAddress -ne '00-00-00-00-00-00' -and $_.LinkLayerAddress -ne 'FF-FF-FF-FF-FF-FF' -and ($_.State -eq 'Reachable' -or $_.State -eq 'Stale' -or $_.State -eq 'Delay' -or $_.State -eq 'Probe')
    } | ForEach-Object { $macs[$_.LinkLayerAddress] = $_.IPAddress }
    return $macs
}

function Send-Report($body) {
    try {
        $json = $body | ConvertTo-Json -Compress
        return Invoke-RestMethod -Uri $Url -Method Post -Body ([System.Text.Encoding]::UTF8.GetBytes($json)) -ContentType 'application/json' -TimeoutSec 20
    } catch {
        Write-Host ('  Could not reach GymSathi: ' + $_.Exception.Message) -ForegroundColor Yellow
        return $null
    }
}

function Find-Mac([string]$ip) {
    $hit = Get-NetNeighbor -AddressFamily IPv4 -IPAddress $ip -ErrorAction SilentlyContinue | Select-Object -First 1
    if (-not $hit -or -not $hit.LinkLayerAddress) {
        (New-Object System.Net.NetworkInformation.Ping).Send($ip, 400) | Out-Null
        $hit = Get-NetNeighbor -AddressFamily IPv4 -IPAddress $ip -ErrorAction SilentlyContinue | Select-Object -First 1
    }
    if ($hit) { return $hit.LinkLayerAddress }
    return $null
}

function Write-Page($client, [string]$html, [string]$go) {
    $stream = $client.GetStream()
    if ($go) {
        $head = "HTTP/1.1 302 Found`r`nLocation: $go`r`nContent-Length: 0`r`nConnection: close`r`n`r`n"
        $bytes = [System.Text.Encoding]::UTF8.GetBytes($head)
    } else {
        $body = [System.Text.Encoding]::UTF8.GetBytes("<!doctype html><meta name=viewport content='width=device-width'><body style='font:18px system-ui;padding:24px'>$html</body>")
        $head = [System.Text.Encoding]::UTF8.GetBytes("HTTP/1.1 200 OK`r`nContent-Type: text/html; charset=utf-8`r`nContent-Length: $($body.Length)`r`nConnection: close`r`n`r`n")
        $bytes = $head + $body
    }
    $stream.Write($bytes, 0, $bytes.Length)
    $stream.Flush()
    $client.Close()
}

# A member taps "Connect my phone" on their page while on the gym's Wi-Fi: their phone comes here
function Answer($client) {
    try {
        $client.ReceiveTimeout = 3000
        $reader = New-Object System.IO.StreamReader($client.GetStream())
        $first = $reader.ReadLine()
        $from = $client.Client.RemoteEndPoint.Address.ToString()
        if ($first -notmatch '^GET /pair\?t=([^ ]+) ') { Write-Page $client 'GymSathi attendance is running.' $null; return }
        $ticket = [System.Uri]::UnescapeDataString($Matches[1])
        $mac = Find-Mac $from
        if (-not $mac) { Write-Page $client 'Could not see this phone. Make sure it is on the gym Wi-Fi and try again.' $null; return }
        $r = Send-Report @{ pair = $ticket; device = (Get-Code $mac); desk = "$(Get-MyAddress):$Port" }
        if ($r -and $r.ok) {
            Write-Host ("  Phone connected for " + $r.name) -ForegroundColor Green
            Write-Page $client '' $r.back
        } else {
            Write-Page $client 'This link has expired. Open your GymSathi page again and tap Connect.' $null
        }
    } catch {
        try { $client.Close() } catch { }
    }
}

Write-Host ''
Write-Host '  GymSathi automatic attendance' -ForegroundColor Cyan
Write-Host '  __NAME__'
Write-Host '  Keep this window open. You can minimise it.'
Write-Host ''

$listener = New-Object System.Net.Sockets.TcpListener([System.Net.IPAddress]::Any, $Port)
try { $listener.Start() } catch { Write-Host "  Port $Port is busy. Is the program already open in another window?" -ForegroundColor Red; Read-Host 'Press Enter to close'; exit }

$next = Get-Date
while ($true) {
    if ((Get-Date) -ge $next) {
        $next = (Get-Date).AddSeconds($Every)
        $phones = Get-Phones
        $codes = @($phones.Keys | ForEach-Object { Get-Code $_ })
        $r = Send-Report @{ desk = "$(Get-MyAddress):$Port"; devices = $codes }
        if ($r -and $r.ok) {
            $msg = '  ' + (Get-Date -Format 'h:mm tt') + '  ' + $codes.Count + ' devices on Wi-Fi'
            if ($r.new -gt 0) { $msg += ', ' + $r.new + ' member(s) just came in' }
            Write-Host $msg
        }
    }
    while ($listener.Pending()) { Answer $listener.AcceptTcpClient() }
    Start-Sleep -Milliseconds 300
}
