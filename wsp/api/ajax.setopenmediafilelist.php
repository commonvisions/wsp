<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version 6.8
 * @lastchange 2018-09-17
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();

if (isset($_REQUEST['fkid']) && trim($_REQUEST['fkid'])!=''):
	if (is_array($_SESSION['openmedia'])):
		if (in_array(trim($_REQUEST['fkid']), $_SESSION['openmedia'])):
			$remove = array_keys($_SESSION['openmedia'], trim($_REQUEST['fkid']));
			$_SESSION['openmedia'][intval($remove[0])] = '';
		else:
			$_SESSION['openmedia'][] = trim($_REQUEST['fkid']);
		endif;
	else:
		$_SESSION['openmedia'] = array(trim($_REQUEST['fkid']));
	endif;
	
	if (isset($_REQUEST['stat']) && trim($_REQUEST['stat'])=='open'):
		$_SESSION['openmedia'][] = trim($_REQUEST['fkid']);
	endif;
	$_SESSION['openmedia'] = array_unique($_SESSION['openmedia']);
endif;
// EOF ?>
