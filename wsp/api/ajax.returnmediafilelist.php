<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version 6.9
 * @lastchange 2019-10-16
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();

    $wspdir = str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".($_SESSION['wspvars']['wspbasediradd'] ?? "")."/".($_SESSION['wspvars']['wspbasedir'] ?? "")));
	
    require $wspdir.'/data/include/globalvars.inc.php';
	require $wspdir.'/data/include/wsplang.inc.php';
	require_once $wspdir."/data/include/dbaccess.inc.php";
	require_once $wspdir."/data/include/funcs.inc.php";
	require $wspdir."/data/include/filesystemfuncs.inc.php";
	require $wspdir."/data/include/errorhandler.inc.php";
	require $wspdir."/data/include/siteinfo.inc.php";

    $fsizes = array('Byte', 'KB', 'MB', 'GB', 'TB');
    $folder = array();
    $mysortlist = array();

    if (isset($_POST) && isset($_POST['fkid'])): $fkid = intval($_POST['fkid']); else: $fkid = 0; endif;

    wspRequireMediaFolder($_SESSION['fullstructure'][$fkid]['folder'] ?? '');
    $files_sql = "SELECT * FROM `wspmedia` WHERE `mediafolder` = '".escapeSQL($_SESSION['fullstructure'][$fkid]['folder'] ?? '')."' AND `filename` !='' ";
    if (isset($_POST) && isset($_POST['sort']) && $_POST['sort']=='date'):
        $files_sql.= " ORDER BY `filedate`";
    elseif (isset($_POST) && isset($_POST['sort']) && $_POST['sort']=='size'):
        $files_sql.= " ORDER BY `filesize`";
    else: // name
        $files_sql.= " ORDER BY `filename`";
    endif;

    $files_res = doSQL($files_sql);		
    $countdelete = 0;
    
    $display = htmlspecialchars((string) ($_POST['display'] ?? 'list'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if ($files_res['num']>0) {
        foreach ($files_res['set'] AS $fresk => $fresv) {
            if (isset($_POST['stat']) && trim($_POST['stat'])=='countdelete') {
                if(intval($fresv['embed'])>0) {
                    $countdelete++;
                }
            }
            else {
                echo "<li class=\"file ".$display."\" id=\"".trim($fresv['filekey'])."\"><ul class=\"filedata ".$display."\">";
                echo "<li class='filegrabber ".$display."'>&nbsp;</li>";
                echo "<li class='fileicon ".$display."'>";
                echo "</li>";
                echo "<li class='filename ".$display."'>";
                $d_sql = "SELECT `filedesc` FROM `mediadesc` WHERE `mediafile` = '".escapeSQL(rtrim($fresv['mediafolder'], "/") . "/" . $fresv['filename'])."'";
                $d_res = doSQL($d_sql);		
                if ($d_res['num']>0):
                    if (trim($d_res['set'][0]['filedesc'])!=''):
                        echo "<em>" . htmlspecialchars(trim($d_res['set'][0]['filedesc']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</em>";
                    else:
                        echo htmlspecialchars(trim($fresv['filename']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    endif;
                else:
                    echo htmlspecialchars(trim($fresv['filename']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                endif;
                echo "</li>";
                echo "<li class='filesize ".$display."'>"; //'
                $sf = 0;
                $calcsize = intval($fresv['filesize']); 
                while ($calcsize>1024):
                    $calcsize = ($calcsize/1024);
                    $sf++;
                endwhile;
                $facts = unserializeBroken($fresv['filedata']);
                if($facts['size']!=""):
                    echo $facts['size']." ".returnIntLang('str px', false)." , ";
                endif;
                echo round($calcsize,0)." ".$fsizes[$sf];
                echo "</li>";
                echo "<li class='filedate ".$display."'>".date("Y-m-d H:i:s", intval($fresv['filedate']))."</li>";
                echo "<li class='fileaction ".$display."'>";
                $mediaPath = rtrim($fresv['mediafolder'], '/') . '/' . $fresv['filename'];
                $detailsCall = htmlspecialchars('showDetails(' . json_encode($mediaPath, JSON_INVALID_UTF8_SUBSTITUTE) . ');', ENT_QUOTES, 'UTF-8');
                echo '<span id="btn_detailsfile" class="bubblemessage green" onclick="' . $detailsCall . '">' . returnIntLang('bubble view', false) . '</span> ';
                if(intval($fresv['embed'])>0):
                    echo "<span class=\"bubblemessage red disabled\">".returnIntLang('bubble delete', false)."</span></li>";
                else:
                    echo "<span class=\"bubblemessage red\" onClick=\"if(confirm('". returnIntLang('confirm delete file', false) ."')) {confirmDeleteFile('".trim($fresv['filekey'])."');};\">".returnIntLang('bubble delete', false)."</span></li>";
                endif;
                echo "</li>";
                echo "<li class='closefile ".$display."'>&nbsp;</li>";
                echo "</ul></li>";
            }
        }
    }
    else {
        if (isset($_POST['stat']) && trim($_POST['stat'])=='countdelete') {
            //
        }
        else {
            echo "<li class=\"file ".$display." ui-sortable-helper\" id=\"\">&nbsp;</li>";
        }
    }
    
    if (isset($_POST['stat']) && trim($_POST['stat'])=='countdelete') {
        echo intval($countdelete);
    }
