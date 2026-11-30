<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version GIT
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();

	$stat = (($_SESSION['wspvars']['showhideInvStruc'] ?? '')=="hide") ? 'show' : 'hide';
	$_SESSION['wspvars']['showhideInvStruc'] = $stat;
	echo $stat;
