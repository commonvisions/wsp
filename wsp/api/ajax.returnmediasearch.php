<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version 6.8
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();

	$wspdir = str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".($_SESSION['wspvars']['wspbasediradd'] ?? "")."/".($_SESSION['wspvars']['wspbasedir'] ?? "")));

	require $wspdir.'/data/include/globalvars.inc.php';
	require $wspdir.'/data/include/wsplang.inc.php';
	require_once $wspdir.'/data/include/funcs.inc.php';
	require $wspdir."/data/include/errorhandler.inc.php";
	require $wspdir."/data/include/siteinfo.inc.php";

	$fullmediastructure = $_SESSION['xajaxmediastructure'];
	ksort($fullmediastructure);
	$fsizes = array('Byte', 'KB', 'MB', 'GB', 'TB');
	$folder = array();
	$mysortlist = array();

if (isset($_POST) && isset($_POST['search']) && strlen(trim($_POST['search']))>2):
	$resultset = array();
	foreach ($fullmediastructure AS $fk => $fv):
		foreach ($fv AS $mk => $mv):
			if (stristr($mv['filename'], trim($_POST['search']))>=0 && !(stristr($mv['filename'], trim($_POST['search'])))===false):
				$resultset[$mk] = $mv;
			else:
				if (stristr($mv['description'], trim($_POST['search']))>=0 && !(stristr($mv['description'], trim($_POST['search'])))===false):
					$resultset[$mk] = $mv;
				else:
					if (stristr($mv['keywords'], trim($_POST['search']))>=0 && !(stristr($mv['keywords'], trim($_POST['search'])))===false):
						$resultset[$mk] = $mv;
					endif;
				endif;
			endif;
		endforeach;
	endforeach;
	if (count($resultset)>0):
		if (isset($_POST) && isset($_POST['sort']) && $_POST['sort']=='date'):
			foreach ($resultset AS $mfk => $mfv):
				$sortlist[$mfk] = $mfv['lastchange'];
			endforeach;
		elseif (isset($_POST) && isset($_POST['sort']) && $_POST['sort']=='size'):
			foreach ($resultset AS $mfk => $mfv):
				$sortlist[$mfk] = $mfv['filesize'];
			endforeach;
		else: // name
			foreach ($resultset AS $mfk => $mfv):
				$sortlist[$mfk] = $mfk;
			endforeach;
		endif;
		asort($sortlist);
		$display = htmlspecialchars((string) ($_POST['display'] ?? 'list'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		echo "<legend>".returnIntLang('media searched filestructure', true)."</legend>";		
		echo "<ul id=\"foundfiles\">";
		foreach ($sortlist AS $sk => $sv):
			echo "<li class=\"file ".$display."\"><ul class=\"filedata ".$display."\">";
			echo "<li class='filegrabber ".$display."'>&nbsp;</li>";
			echo "<li class='fileicon ".$display."'>";
			if ($resultset[$sk]['thumbnail']!=''):
				echo "<img src=\"".htmlspecialchars($resultset[$sk]['thumbnail'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."\" class=\"thumb\" onClick=\"showDetails('');\">";
			endif;
			echo "</li>";
			echo "<li class='filename ".$display."'>"; //'
			if ($resultset[$sk]['description']!=''):
				echo "<em>".htmlspecialchars($resultset[$sk]['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</em>";
			else:
				echo htmlspecialchars((string) $sk, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			endif;
			echo "</li>";
			echo "<li class='filesize ".$display."'>"; //'
			$sf = 0;
			$calcsize = $resultset[$sk]['filesize']; 
			while ($calcsize>1024):
				$calcsize = ($calcsize/1024);
				$sf++;
			endwhile;
			echo htmlspecialchars((string) $resultset[$sk]['size'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')." ".returnIntLang('str px', false)." , ".round($calcsize,0)." ".$fsizes[$sf];
			echo "</li>";
			echo "<li class='filedate ".$display."'>".date("Y-m-d H:i:s", $resultset[$sk]['lastchange'])."</li>";
			echo "<li class='fileaction ".$display."'>";
			echo "<span id=\"btn_detailsfile\" class=\"bubblemessage green\" onClick=\"showDetails('');\">".returnIntLang('bubble view', false)."</span> ";
			if(($resultset[$sk]['inuse'])):
				echo "<span class=\"bubblemessage orange disabled\">".returnIntLang('bubble rename', false)."</span> <span class=\"bubblemessage red disabled\">".returnIntLang('bubble delete', false)."</span></li>";
			else:
				echo "<span class=\"bubblemessage orange\" onclick=\"changeFileName(''); \">".returnIntLang('bubble rename', false)."</span> <span class=\"bubblemessage red\" onClick=\"delFile('');\">".returnIntLang('bubble delete', false)."</span></li>";
			endif;
			echo "</li>";
			echo "<li class='closefile ".$display."'>&nbsp;</li>";
			echo "</ul></li>";
		endforeach;
		echo "</ul>";
	else:
		echo "<legend>".returnIntLang('media searched filestructure', true)."</legend>";
		echo "<p>".returnIntLang('mediasearch no results').".</p>";
	endif;
endif;
// EOF ?>
