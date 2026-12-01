<?php
if (isset($_SERVER['HTTP_X_PROFILE'])) {
	$GLOBALS['__exc'] = new ExcimerProfiler();
	$GLOBALS['__exc']->setPeriod(0.0005);
	$GLOBALS['__exc']->setEventType(EXCIMER_CPU);
	$GLOBALS['__exc']->start();
	register_shutdown_function(function () {
		$p = $GLOBALS['__exc']; $p->stop();
		file_put_contents('/tmp/exc/' . getmypid() . '-' . hrtime(true) . '.txt', $p->getLog()->formatCollapsed());
	});
}
