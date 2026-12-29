<?php
// Upstream 1.0.2 uses implicit nullable parameters, deprecated in PHP 8.4.
if(PHP_SAPI!=='cli')exit(1);
$file=__DIR__.'/../vendor/jumbojett/openid-connect-php/src/OpenIDConnectClient.php';
$src=file_get_contents($file);
if(!preg_match('/(?<!\?)string \$\w+ = null/',$src))return;
if(hash('sha256',$src)!=='77e9fd82a5977de3557e209082a51d7ea51feb43fdc94e3b231bf1bde83fbaeb')throw new RuntimeException('Review changed OIDC dependency before patching');
$out=preg_replace('/(?<!\?)string (\$\w+ = null)/','?string $1',$src,-1,$count);
if($count!==12 || file_put_contents($file.'.next',$out)!==strlen($out)||!rename($file.'.next',$file))throw new RuntimeException('OIDC patch failed');
