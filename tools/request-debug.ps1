param(
  [string]$Url = "http://localhost/clinic-hamis/backend/api/auth/me",
  [ValidateSet("GET","POST","PATCH","DELETE")]
  [string]$Method = "GET",
  [string]$JsonBody = ""
)

try {
  if ($Method -eq "GET" -or $Method -eq "DELETE") {
    $res = Invoke-WebRequest -Uri $Url -Method $Method -UseBasicParsing
  } else {
    $res = Invoke-WebRequest -Uri $Url -Method $Method -UseBasicParsing -ContentType "application/json" -Body $JsonBody
  }

  "STATUS: $($res.StatusCode)"
  $res.Content
}
catch {
  $ex = $_.Exception
  if ($ex.Response -ne $null) {
    $resp = $ex.Response
    $stream = $resp.GetResponseStream()
    $reader = New-Object System.IO.StreamReader($stream)
    $content = $reader.ReadToEnd()
    "STATUS: $([int]$resp.StatusCode)"
    $content
  }
  else {
    $ex.Message
  }
}

