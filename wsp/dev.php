<?php
/**
 * @author stefan@covi.de
 * @since 3.1
 * @version GIT
 * @deprecated
 */

// start session -----------------------------
require ("./data/include/generichead.inc.php");

header('location: ./index.php');
die('access is denied');
