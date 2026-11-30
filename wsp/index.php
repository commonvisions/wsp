<?php
/**
 * Startseite von WSP3
 * @author stefan@covi.de
 * @since 3.1
 * @version GIT
 */

/* base includes ----------------------------- */
require ("./data/include/generichead.inc.php");

// define actual system position -------------
$_SESSION['wspvars']['lockstat'] = ''; // beschreibt als string, ob hier eine rechte-sperre vorliegt
$_SESSION['wspvars']['menuposition'] = 'index'; // string mit der aktuellen position fuer backend-auswertung
$_SESSION['wspvars']['mgroup'] = 1; // aktive menuegruppe
$_SESSION['wspvars']['fpos'] = $_SERVER['PHP_SELF']; // fuer den eintrag im logfile sowie die entsprechende ueberpruefung der fposcheck
$_SESSION['wspvars']['fposcheck'] = false; // bestimmt, ob ein bereich fuer andere benutzer gesperrt wird (true), wenn sich hier schon ein benutzer befindet, oder nicht (false)
$_SESSION['wspvars']['preventleave'] = false; // tells user, to save data before leaving page
/* second includes --------------------------- */
require ("./data/include/checkuser.inc.php");
require ("./data/include/errorhandler.inc.php");
require ("./data/include/siteinfo.inc.php");
/* define page specific vars ----------------- */

// check for request password
if (isset($_GET['requestpass'])):
	$_SESSION['extendedlogin'] = false;
	$_SESSION['cookiecheck'] = 'pass';
else:
	$_SESSION['cookiecheck'] = '';
endif;
// enable extended login field with ftp-data
if (isset($_GET['extendedlogin'])):
	$_SESSION['extendedlogin'] = true;
	$_SESSION['cookiecheck'] = '';
endif;
// disable extended login field 
if (isset($_GET['disableextended'])):
	$_SESSION['extendedlogin'] = false;
	$_SESSION['cookiecheck'] = '';
endif;

// A reset link expires and becomes invalid as soon as the password changes.
$resetToken = $_POST['reset_token'] ?? $_GET['reset'] ?? null;
$resetAccount = null;
if (is_string($resetToken) && (defined('DB_PASS') && DB_PASS !== '')
    && preg_match('/\A([1-9][0-9]{0,9})\.([0-9]{10})\.([a-f0-9]{64})\z/', $resetToken, $parts)
    && (int) $parts[2] >= time()) {
    $resetId = (int) $parts[1];
    $account = doSQL("SELECT `pass` FROM `restrictions` WHERE `rid` = $resetId AND `usertype` > 0");
    if ($account['num'] === 1) {
        $stored = $account['set'][0]['pass'];
        $signature = hash_hmac('sha256', "$resetId.{$parts[2]}.$stored", DB_PASS);
        if (hash_equals($signature, $parts[3])) {
            $resetAccount = $resetId;
            $password = $_POST['reset_password'] ?? null;
            if (is_string($password) && strlen($password) >= 12 && strlen($password) <= 1024
                && $password === ($_POST['reset_repeat'] ?? null) && wspPreparePasswordStorage()) {
                $hash = escapeSQL(wspHashPassword($password));
                $previous = escapeSQL($stored);
                $changed = doSQL("UPDATE `restrictions` SET `pass` = '$hash' WHERE `rid` = $resetId"
                    . " AND BINARY `pass` = '$previous' AND `usertype` > 0");
                if ($changed['aff'] === 1) {
                    doSQL("DELETE FROM `security` WHERE `userid` = $resetId");
                    header('Location: index.php', true, 303);
                    exit;
                }
            }
        }
    }
}

if ($resetToken !== null) {
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    if ($resetAccount === null) {
        http_response_code(400);
        exit('Der Link ist ungültig oder abgelaufen.');
    }
    if (isset($_POST['reset_token'])) {
        http_response_code(422);
    }
    header('Content-Type: text/html; charset=UTF-8');
    $token = htmlspecialchars($resetToken, ENT_QUOTES, 'UTF-8');
    ?>
    <!doctype html>
    <html lang="de">
    <meta charset="utf-8">
    <title>WSP-Passwort zurücksetzen</title>
    <h1>WSP-Passwort zurücksetzen</h1>
    <?php if (isset($_POST['reset_token'])): ?>
        <p>Das Passwort konnte nicht gespeichert werden. Prüfe die Eingaben und versuche es erneut.</p>
    <?php endif; ?>
    <form method="post" action="index.php">
        <input type="hidden" name="reset_token" value="<?= $token ?>">
        <p><label>Neues Passwort <input type="password" name="reset_password" minlength="12" maxlength="1024" autocomplete="new-password" required></label></p>
        <p><label>Passwort wiederholen <input type="password" name="reset_repeat" minlength="12" maxlength="1024" autocomplete="new-password" required></label></p>
        <button type="submit">Passwort speichern</button>
    </form>
    </html>
    <?php
    exit;
}

// Give the same response for every address.
if (isset($_POST['loginmail'])) {
    $_SESSION['cookiecheck'] = 'requested';
    $email = $_POST['loginmail'];
    $configuredUrl = trim((string) ($_SESSION['wspvars']['workspaceurl'] ?? ''));
    if ($configuredUrl !== '' && !str_contains($configuredUrl, '://')) {
        $configuredUrl = (wspUsesHttps() ? 'https://' : 'http://') . $configuredUrl;
    }
    $base = parse_url($configuredUrl);
    if (is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL)
        && (defined('DB_PASS') && DB_PASS !== '') && isset($base['host'], $base['scheme'])
        && in_array($base['scheme'], ['http', 'https'], true)
        && time() >= (int) ($_SESSION['wspResetRequestAfter'] ?? 0)) {
        $_SESSION['wspResetRequestAfter'] = time() + 60;
        $mail = escapeSQL(trim($email));
        $account = doSQL("SELECT `rid`, `realmail`, `pass` FROM `restrictions` WHERE `realmail` = '$mail' AND `usertype` > 0");
        if ($account['num'] === 1) {
            $user = $account['set'][0];
            $expires = time() + 900;
            $payload = $user['rid'] . '.' . $expires;
            $signature = hash_hmac('sha256', $payload . '.' . $user['pass'], DB_PASS);
            $link = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '')
                . rtrim($base['path'] ?? '', '/') . '/' . rawurlencode($_SESSION['wspvars']['wspbasedir'])
                . '/index.php?reset=' . $payload . '.' . $signature;
            $from = 'noreply@' . $base['host'];
            checkandsendMail([
                'mailTo' => [[$user['realmail'], '']],
                'mailCC' => [],
                'mailBCC' => [],
                'mailFrom' => [$from, 'WSP'],
                'mailReply' => [$from, 'WSP'],
                'mailReturnPath' => $from,
                'mailSubject' => 'WSP – Passwort zurücksetzen',
                'mailTXT' => "Dieser Link zum Zurücksetzen deines WSP-Passworts ist 15 Minuten gültig:\n" . $link,
                'useHTML' => 0,
            ]);
        }
    }
}

// DO login
if (($_POST['loginfield'] ?? '') === 'go' && is_string($_POST['loginuser'] ?? null) && is_string($_POST['loginpassword'] ?? null)) {
    if (time() < (int) ($_SESSION['wspLoginRetryAfter'] ?? 0)) {
        http_response_code(429);
        header('Retry-After: ' . ($_SESSION['wspLoginRetryAfter'] - time()));
        exit('Bitte warte einen Moment und versuche es erneut.');
    }
	$login_sql = "SELECT * FROM `restrictions` WHERE `user` = '".escapeSQL($_POST['loginuser'])."' AND `usertype` != '0'";
	$login_res = doSQL($login_sql);

	if ($login_res['num'] === 1 && wspVerifyPassword($_POST['loginpassword'], $login_res['set'][0]['pass'])) {
        unset($_SESSION['wspLoginRetryAfter'], $_SESSION['wspLoginFailures']);
        $previousToken = $_SESSION['wspvars']['usevar'] ?? '';
        if (is_string($previousToken) && preg_match('/\A[a-f0-9]{32}\z/', $previousToken)) {
            doSQL("DELETE FROM `security` WHERE `usevar` = '$previousToken'");
        }
        if (!session_regenerate_id(true)) {
            http_response_code(500);
            exit;
        }
        wspUpgradePassword((int) $login_res['set'][0]['rid'], $_POST['loginpassword'], $login_res['set'][0]['pass']);
		$sessionToken = bin2hex(random_bytes(16));
		$_SESSION['wspvars']['usevar'] = $sessionToken;
		$sql = "INSERT INTO `security` SET 
			`referrer` = '".escapeSQL(substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 12))."',
			`userid` = '".intval($login_res['set'][0]['rid'])."',
			`timevar` = '".time()."',
			`usevar` = '" . escapeSQL($_SESSION['wspvars']['usevar']) . "',
			`logintime` = '".time()."',
			`position` = 'loginattempt',
			`useragent` = '".escapeSQL($_SERVER['HTTP_USER_AGENT'] ?? '')."'"; //'
		$log = doSQL($sql);
        if ($log['aff'] !== 1) {
            unset($_SESSION['wspvars']['usevar']);
            http_response_code(500);
            exit;
        }
        $ftp = false; $ftpt = 0;
		if (!(isset($_SESSION['wspvars']['ftpusage'])) || (isset($_SESSION['wspvars']['ftpusage']) && $_SESSION['wspvars']['ftpusage']!==false)) {
			while ($ftp===false && $ftpt<3) {
				$ftp = doFTP();
				$ftpt++;
			}
		}
		if ($ftp) {
            mkdir($_SERVER['DOCUMENT_ROOT'].'/'.$_SESSION['wspvars']['wspbasediradd'].'/'.$_SESSION['wspvars']['wspbasedir'].'/tmp/'.$_SESSION['wspvars']['usevar'], 0777);
			chmod($_SERVER['DOCUMENT_ROOT'].'/'.$_SESSION['wspvars']['wspbasediradd'].'/'.$_SESSION['wspvars']['wspbasedir'].'/tmp/'.$_SESSION['wspvars']['usevar'], 0777);
			copySkel($_SERVER['DOCUMENT_ROOT'].'/'.$_SESSION['wspvars']['wspbasediradd'].'/'.$_SESSION['wspvars']['wspbasedir'].'/media/skel', $_SERVER['DOCUMENT_ROOT'].'/'.$_SESSION['wspvars']['wspbasediradd'].'/'.$_SESSION['wspvars']['wspbasedir'].'/tmp/'.$_SESSION['wspvars']['usevar']);
			if (intval($login_res['set'][0]['usertype'])==1):
				for ($r=0;$r<count($_SESSION['wspvars']['rightabilities']);$r++):
					$changerights[$_SESSION['wspvars']['rightabilities'][$r]] = 1;
				endfor;
				$sql = "UPDATE `restrictions` SET rights = '".serialize($changerights)."', idrights = '' WHERE `rid` = ".intval($login_res['set'][0]['rid']);
				doSQL($sql);
			endif;
			
			$sql = "INSERT INTO `securitylog` SET `uid` = ".intval($login_res['set'][0]['rid']).", `lastposition` = '/".$_SESSION['wspvars']['wspbasedir']."/index.php', `lastaction` = 'login', `lastchange` = '".time()."'";
			doSQL($sql);
            
            unset($_SESSION['pathmid']);
			
			$_SESSION['wspvars']['createpdf'] = "nocheck";
            $createpdf_last = doResultSQL("SELECT `varvalue` FROM `wspproperties` WHERE `varname` = 'createpdf'");
			if (intval($createpdf_last)>=(time()-2592000)) {
                $_SESSION['wspvars']['createpdf'] = "checked";
            }
			
			$_SESSION['wspvars']['createimagefrompdf'] = "nocheck";
			$createimagefrompdf_last = doResultSQL("SELECT `varvalue` FROM `wspproperties` WHERE `varname` = 'createimagefrompdf'");
			if (intval($createimagefrompdf_last)>=(time()-2592000)) {
                $_SESSION['wspvars']['createimagefrompdf'] = "checked";
            }
			
			$_SESSION['wspvars']['createimage'] = "nocheck";
			$createimage_last = doResultSQL("SELECT `varvalue` FROM `wspproperties` WHERE `varname` = 'createimage'");
			if (intval($createimage_last)>=(time()-2592000)) {
                $_SESSION['wspvars']['createimage'] = "checked";
            }
			
			$_SESSION['wspvars']['createthumbfromimage'] = "nocheck";
			$createthumbfromimage_last = doResultSQL("SELECT `varvalue` FROM `wspproperties` WHERE `varname` = 'createthumbfromimage'");
			if (intval($createthumbfromimage_last)>=(time()-2592000)) {
                $_SESSION['wspvars']['createthumbfromimage'] = "checked";
			}

			$loginindex = true;
			// do checkuser
			ftp_close($ftp);
			$_SESSION['wspvars']['ftpcon'] = true;
        
		} else {

			$sql = "INSERT INTO `securitylog` SET `uid` = ".intval($login_res['set'][0]['rid']).", `lastposition` = '/".$_SESSION['wspvars']['wspbasedir']."/index.php', `lastaction` = 'login', `lastchange` = '".time()."'";
			$log = doSQL($sql);
			$_SESSION['wspvars']['directwriting'] = false;
			@mkdir($_SERVER['DOCUMENT_ROOT'].'/'.$_SESSION['wspvars']['wspbasediradd'].'/'.$_SESSION['wspvars']['wspbasedir'].'/tmp/', 0777);
			$mdstat = @mkdir($_SERVER['DOCUMENT_ROOT'].'/'.$_SESSION['wspvars']['wspbasediradd'].'/'.$_SESSION['wspvars']['wspbasedir'].'/tmp/'.$_SESSION['wspvars']['usevar'], 0777);
			if ($mdstat===true) {
				$mfstat = fopen($_SERVER['DOCUMENT_ROOT'].'/'.$_SESSION['wspvars']['wspbasediradd'].'/'.$_SESSION['wspvars']['wspbasedir'].'/tmp/'.$_SESSION['wspvars']['usevar'].'/test.txt', 'w');
				if ($mfstat!==false) {
					$_SESSION['wspvars']['directwriting'] = true;
					fclose($mfstat);
				}
			}
			
			if (isset($_POST['ignoreftp']) && $_POST['ignoreftp']=='1') {
                addWSPMsg('noticemsg', returnIntLang('try to handle login without ftp', false));
                $loginindex = true;
			} 
			else if ($_SESSION['wspvars']['directwriting']===true) {
				if (file_exists("./data/include/ftpaccess.inc.php")) {
					addWSPMsg('noticemsg', returnIntLang('use wsp with direct writing', false));
				}			
				$_SESSION['wspvars']['ftpcon'] = false;
				$loginindex = true;
			}
			else {
                addWSPMsg('errormsg', returnIntLang('wsp could not connect to filesystem', false));
                $loginindex = false;
                $_SESSION['wspvars']['usevar'] = false;
                $failedToken = escapeSQL($sessionToken);
                doSQL("DELETE FROM `security` WHERE `usevar` = '$failedToken'");
            }
		}
		if (isset($loginindex)) {
            require ("./data/include/checkuser.inc.php");
		}
	}
	else {
        $_SESSION['wspLoginFailures'] = (int) ($_SESSION['wspLoginFailures'] ?? 0) + 1;
        if ($_SESSION['wspLoginFailures'] >= 5) {
            $_SESSION['wspLoginRetryAfter'] = time() + 30;
        }
        addWSPMsg('errormsg', returnIntLang('logindata failure username or password', false));
	}

}

// check for login stat
if ((int) ($_SESSION['wspvars']['actusersid'] ?? 0) > 0
    && (int) ($_SESSION['wspvars']['userid'] ?? 0) > 0
    && array_key_exists('usevar', $_SESSION['wspvars'] ?? [])) {
    $loginindex = true;
}

/* include head ------------------------------ */
require ("./data/include/header.inc.php");

if (array_key_exists('rights', $_SESSION['wspvars'] ?? []) && $loginindex===true) {
	// include menu if logged in 
	require ("./data/include/wspmenu.inc.php");
}

if (array_key_exists('wspvars', $_SESSION) && array_key_exists('rights', $_SESSION['wspvars']) && $loginindex===true): ?>
	<div id="contentholder">
		<div class="card">
			<div class="card-header breadcrumb">
				<?php echo returnIntLang('home dashboard'); ?>
			</div>
		</div>
		<div class="row">
            <div class="col-12 col-lg-6 col-xl-4">
                <div class="card">
                    <div class="card-header">
                        <?php echo cardOpenerCloser(returnIntLang('home welcome'), 'index_home', stat: 1); ?>
                    </div>
                    <div class="card-body" id="index_home">
                        <?php echo sprintf(returnIntLang('home intro'), $_SESSION['wspvars']['workspaceurl']); ?>
                    </div>
                </div>
            </div>
            <?php
            if (array_key_exists('wspvars', $_SESSION) && array_key_exists('rights', $_SESSION['wspvars']) && array_key_exists('contents', $_SESSION['wspvars']['rights']) && $_SESSION['wspvars']['rights']['contents']!=0): ?>
            <div class="col-12 col-lg-6 col-xl-4">
                <div class="card">
                    <div class="card-header">
                        <?php echo cardOpenerCloser(returnIntLang('home edited'), 'index_lasteditinfo_fieldset'); ?>
                    </div>
                    <div class="card-body" id="index_lasteditinfo_fieldset">
                    <?php

                    $lastedit_sql = "SELECT `cid`, `mid`, `lastchange` FROM `content` WHERE `lastchange` != 0 GROUP BY `mid`, `cid` ORDER BY `lastchange` DESC  LIMIT 0, 10";
                    $lastedit_res = doSQL($lastedit_sql);

                    if ($lastedit_res['num']>0) {
                        foreach ($lastedit_res['set'] AS $lerk => $lerv) {
                            $menuinfo_sql = "SELECT `description` FROM `menu` WHERE `mid` = ".intval($lerv['mid']);
                            $menuinfo_res = doResultSQL($menuinfo_sql);
                            if ($menuinfo_res) {
                                echo "<p><em>".setUTF8($menuinfo_res)."</em> - ".returnIntLang('home edited text')." <em>";
                                echo date(returnIntLang("format date time", false), intval($lerv['lastchange']));
                                echo "</em></p>";
                            }
                        }
                    }

                    ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <?php if (array_key_exists('wspvars', $_SESSION) && array_key_exists('rights', $_SESSION['wspvars']) && array_key_exists('publisher', $_SESSION['wspvars']['rights']) && $_SESSION['wspvars']['rights']['publisher']!=0): ?>
            <div class="col-12 col-lg-6 col-xl-4">
                <div class="card">
                    <div class="card-header">
						<?php echo cardOpenerCloser(returnIntLang('home published'), 'index_lastpublishinfo_fieldset'); ?>
					</div>
                    <div class="card-body" id="index_lastpublishinfo_fieldset">
                    <?php

                    $menuinfo_sql = "SELECT `description`, `changetime` FROM `menu` WHERE `contentchanged` != 1 ORDER BY `changetime` DESC LIMIT 0, 10";
                    $menuinfo_res = doSQL($menuinfo_sql);

                    if ($menuinfo_res['num']>0) {
                        foreach ($menuinfo_res['set'] AS $mirk => $mirv) {
                            echo "<p><em>".$mirv['description']."</em>";
                            if (intval($mirv['changetime'])>0) {
                                echo " - ".returnIntLang('home published text')." <em>".date(returnIntLang("format date time", false), intval($mirv['changetime']))."</em></p>";
                            }
                        }
                    }

                    ?>
                    </div>
                </div>
            </div>
    		<?php endif; ?>
        </div>
        <hr class="clearbreak" />
	<?php else: ?>
		<div id="logincontent">
			<?php 
			

            (new wspBase())->showLogo(echo: true);
            (new wspBase())->showWSPMessages(echo: true);
		
			if (array_key_exists('cookiecheck', $_SESSION) && $_SESSION['cookiecheck']=="requested"):

                echo '<div class="card"><div class="card-body"><p>' ;
                echo returnIntLang('login please log in')." ";
				echo returnIntLang('login pass requested', true); 
				echo " <a href=\"index.php\">".returnIntLang('login return to login', true)."</a>";
                echo '</p></div></div>';

			elseif (array_key_exists('cookiecheck', $_SESSION) && $_SESSION['cookiecheck']=="pass"):

				echo '<div class="card"><div class="card-body"><p>' ;
                echo returnIntLang('login request pass emailinfo', true);
				echo '</p></div></div>';

                ?>
				<form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="POST" id="passrequest" name="passrequest">
				<div class="card">
					<div class="card-header"><?php echo returnIntLang('login request pass', true); ?></div>
					<div class="card-body">
                        <div class="row">
                            <div class="col">
                                <label>
                                    <?php echo returnIntLang('str email', true); ?>
                                    <input name="loginmail" id="loginmail" type="text" value="" autocomplete="false" class="form-control" />
                                </label>
                            </div>
                        </div>
	                </div>
                    <div class="card-footer">
                        <div class="row">
                            <div class="col">
                                <input name="requestfield" type="hidden" value="go"><a href="#" onclick="document.getElementById('passrequest').submit();" class="btn btn-success w-100"><?php echo returnIntLang('str request', true); ?></a>
                            </div>
                            <div class="col">
                                <a class="btn btn-secondary w-100" href="index.php"><?php echo returnIntLang('str cancel', true); ?></a>
                            </div>
                        </div>
                    </div>
                </div>
				</form>
			<?php else: 
				if (array_key_exists('extendedlogin', $_SESSION) && $_SESSION['extendedlogin']): 
					echo '<div class="card"><div class="card-body">';
					echo '<p>' . returnIntLang('extended login info', true) . '</p>'; 
					echo '</div></div>';
				endif; ?>
				<script>
				document.write("<form action=\"<?php echo $_SERVER['PHP_SELF']; ?>\" method=\"POST\" id=\"wsplogin\" name=\"wsplogin\">");
				</script>
				<div class="card">
					<div class="card-header">
						<?php echo returnIntLang('str login', true); ?>
					</div>
					<div class="card-body">
						<div class="row">
							<div class="col">
								<label class="d-inline">
									<?php echo returnIntLang('str username', true); ?>
									<input name="loginuser" id="loginuser" type="text" value="" autofill="false" class="form-control" />
								</label>
							</div>
						</div>
						<div class="row">
							<div class="col">
								<label class="d-inline">
									<?php echo returnIntLang('str password', true); ?>
									<input name="loginpassword" id="loginpassword" type="password" class="form-control" />
								</label>
							</div>
						</div>
						<?php if (key_exists('extendedlogin', $_SESSION) && $_SESSION['extendedlogin']): ?>
							<div class="row">
								<div class="col-6">
									<label class="d-inline">
										<?php echo returnIntLang('editcon ftp host', true); ?>
										<input name="ftpserver" id="ftpserver" type="text" value="" class="form-control" />
									</label>
								</div>
								<div class="col-6">
									<label class="d-inline">
										<?php echo returnIntLang('editcon ftp basedir', true); ?>
										<input name="ftpbasedir" id="ftpbasedir" type="text" value="" class="form-control" />
									</label>
								</div>
							</div>
							<div class="row">
								<div class="col-6">
									<label class="d-inline">
										<?php echo returnIntLang('editcon ftp username', true); ?>
										<input name="ftpuser" id="ftpuser" type="text" value="" class="form-control" />
									</label>
								</div>
								<div class="col-6">
									<label class="d-inline">
										<?php echo returnIntLang('editcon ftp password', true); ?>
										<input name="ftppass" id="ftppass" type="password" value="" class="form-control" />
									</label>
								</div>
							</div>
						<?php elseif (file_exists("./data/include/ftpaccess.inc.php")): ?>
							<tr>
								<td class="tablecell four"><?php echo returnIntLang('login ignore ftp access', true); ?></td>
								<td class="tablecell four"><input type="checkbox" name="ignoreftp" id="ignoreftp" value="1" /></td>
							</tr>
						<?php endif; ?>
					</div>
					<div class="card-footer text-center">
						<script language="JavaScript" type="text/javascript">
						<!--
						
						document.write("<input name='loginfield' type='hidden' value='go'>");
						document.write("<input type='submit' style='visibility:hidden;width:1px;height:1px;-line-height:1px;font-size:1px;' />");
						document.write("<a role='button' onclick=\"$('#wsplogin').submit();\" class='btn btn-primary'><?php echo returnIntLang('btn login', false); ?></a>");
						document.write('</form>');
						
						// -->
						</script>
					</div>
				</div>
				<div class="card">
					<div class="card-body">
						<p><?php echo returnIntLang('login request lostpass', true); ?> <a href="?requestpass"><?php echo returnIntLang('login click here', true); ?></a> <?php echo returnIntLang('login request extendedlogin', true); ?> <?php if (key_exists('extendedlogin', $_SESSION) && $_SESSION['extendedlogin']): ?><a href="?disableextended"><?php echo returnIntLang('extended login disable here', true); ?></a><?php else: ?><a href="?extendedlogin"><?php echo returnIntLang('extended login click here', true); ?></a><?php endif; ?></p>
					</div>
				</div>

			<?php endif; ?>


		</div>
	<?php endif; ?>
</div>
<?php 

include_once ("data/include/footer.inc.php");