param(
    [Parameter(Mandatory)] [string] $KeyPath,
    [Parameter(Mandatory)] [string] $InputPath,
    [Parameter(Mandatory)] [string] $OutputPath
)

$ErrorActionPreference = 'Stop'
$key = [Convert]::FromBase64String((Get-Content -LiteralPath $KeyPath -Raw).Trim())
if ($key.Length -ne 32) { throw 'The recovery key must decode to 32 bytes.' }

$magic = [Text.Encoding]::ASCII.GetBytes('VANORA-GCM1')
$encrypted = [IO.File]::ReadAllBytes($InputPath)
$headerLength = $magic.Length + 12 + 16
$validHeader = $encrypted.Length -ge $headerLength
if ($validHeader) {
    for ($index = 0; $index -lt $magic.Length; $index++) {
        if ($encrypted[$index] -ne $magic[$index]) { $validHeader = $false; break }
    }
}
if (-not $validHeader) {
    throw 'The input is not a supported Vanora workstation archive.'
}

$nonce = [byte[]]::new(12)
$tag = [byte[]]::new(16)
$ciphertext = [byte[]]::new($encrypted.Length - $headerLength)
[Buffer]::BlockCopy($encrypted, $magic.Length, $nonce, 0, $nonce.Length)
[Buffer]::BlockCopy($encrypted, $magic.Length + $nonce.Length, $tag, 0, $tag.Length)
[Buffer]::BlockCopy($encrypted, $headerLength, $ciphertext, 0, $ciphertext.Length)

$plaintext = [byte[]]::new($ciphertext.Length)
$aes = [Security.Cryptography.AesGcm]::new($key, 16)
try {
    $aes.Decrypt($nonce, $ciphertext, $tag, $plaintext, $magic)
    $parent = Split-Path -Parent $OutputPath
    if (-not (Test-Path -LiteralPath $parent)) { New-Item -ItemType Directory -Path $parent -Force | Out-Null }
    [IO.File]::WriteAllBytes($OutputPath, $plaintext)
} finally {
    $aes.Dispose()
    [Array]::Clear($key, 0, $key.Length)
    [Array]::Clear($plaintext, 0, $plaintext.Length)
}
