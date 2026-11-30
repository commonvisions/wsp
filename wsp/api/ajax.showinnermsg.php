<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version 6.8
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();

$messageType = $_POST['msgtype'] ?? null;
if (!in_array($messageType, ['noticemsg', 'errormsg', 'resultmsg'], true)) {
    http_response_code(400);
    exit;
}
echo $_SESSION['wspvars'][$messageType] ?? '';
unset($_SESSION['wspvars'][$messageType]);
