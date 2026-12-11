<?php
$GLOBALS['__ru0'] = getrusage();
register_shutdown_function(function () {
	$a = $GLOBALS['__ru0']; $b = getrusage();
	$cpu = ($b['ru_utime.tv_sec'] - $a['ru_utime.tv_sec']) * 1e3 + ($b['ru_utime.tv_usec'] - $a['ru_utime.tv_usec']) / 1e3
	     + ($b['ru_stime.tv_sec'] - $a['ru_stime.tv_sec']) * 1e3 + ($b['ru_stime.tv_usec'] - $a['ru_stime.tv_usec']) / 1e3;
	@file_put_contents('/tmp/cpu.log', sprintf("%s %s %s %.2f\n", $_SERVER['SERVER_PORT'] ?? '-', ini_get('apc.serializer') . '/' . ini_get('opcache.jit'), strtok($_SERVER['REQUEST_URI'] ?? '-', '?'), $cpu), FILE_APPEND);
});
