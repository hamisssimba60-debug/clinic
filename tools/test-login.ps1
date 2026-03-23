param(
  [string]$Email = "admin@clinic.local",
  [string]$Password = "Admin123!"
)

$uri = "http://localhost/clinic-hamis/backend/api/auth/login"
$body = @{ email = $Email; password = $Password } | ConvertTo-Json

try {
  $response = Invoke-RestMethod -Uri $uri -Method Post -ContentType "application/json" -Body $body -SessionVariable session
  $response | ConvertTo-Json -Depth 10
}
catch {
  if ($_.Exception.Response -ne $null) {
    $reader = New-Object System.IO.StreamReader($_.Exception.Response.GetResponseStream())
    $reader.ReadToEnd()
  }
  else {
    $_.Exception.Message
  }
}

