<?php
// Skapar värdet till 'password_hash' i web/app/config.php.
//   php bin/hash-password.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Endast kommandorad.');
}
fwrite(STDERR, 'Lösenord: ');
if (stream_isatty(STDIN)) {
    shell_exec('stty -echo');
}
$pw = rtrim((string)fgets(STDIN), "\r\n");
if (stream_isatty(STDIN)) {
    shell_exec('stty echo');
    fwrite(STDERR, "\n");
}
if (strlen($pw) < 10) {
    fwrite(STDERR, "Välj minst 10 tecken.\n");
    exit(1);
}
echo password_hash($pw, PASSWORD_DEFAULT), "\n";
