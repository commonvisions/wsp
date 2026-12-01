<?php
/**
 * Verwaltung von Dateien
 * @author stefan@covi.de
 * @since 3.1
 * @version GIT
 * 
 * 2023-01-05
 * Fixed error with undefined $thisimgdata
 * Fixed error with $used 
 * 2025-01-19
 * Fixed detection of php-files in media folders
 * 2025-05-22
 * Fixed removal of files that had upload-errors
 * 
 */

if (!(function_exists("fileUsage"))):
function fileUsage($path, $file) {
	$used = array();
	$replacefile = str_replace("/media/", "/", $file);
	$replacefile = str_replace("/images/", "/", $replacefile);
	$replacefile = str_replace("/screen/", "/", $replacefile);
	$replacefile = str_replace("/download/", "/", $replacefile);
	$replacefile = str_replace("/fonts/", "/", $replacefile);
	$replacefile = str_replace("/video/", "/", $replacefile);
	$replacefile = str_replace("//", "/", str_replace("//", "/", str_replace("//", "/", str_replace("//", "/", $replacefile))));
    $file = strtolower($replacefile);
        
	// check contents and menupoints
	$sql = "SELECT c.`mid` FROM `content` AS c, `menu` AS m WHERE c.`valuefields` LIKE '%".$file."%' AND c.`trash` = 0 AND m.`trash` = 0 AND c.`mid` > 0 AND c.`mid` = m.`mid`";
	$res = doSQL($sql);
    if ($res['num']>0):
        foreach ($res['set'] AS $rsk => $rsv):
            $used[] = $rsv['mid'];
            $usetype[] = 'content';
        endforeach;
    endif;
    
	$sql = "SELECT c.`mid` FROM `globalcontent` AS g, `content` AS c, `menu` AS m WHERE g.`id` = c.`globalcontent_id` AND (g.`valuefield` LIKE '%" . $file . "%') AND g.`trash` = 0 AND c.`trash` = 0 AND m.`trash` = 0 AND c.`mid` > 0 AND c.`mid` = m.`mid`";
	$res = doSQL($sql);
    if ($res['num']>0):
        foreach ($res['set'] AS $rsk => $rsv):
            $used[] = $rsv['mid'];
            $usetype[] = 'global';
        endforeach;
    endif;
    
	$sql = "SELECT `mid` FROM `menu` WHERE (`imageon`='" . $file . "' OR `imageoff`='" . $file . "' OR `imageakt`='" . $file . "' OR `imageclick`='" . $file . "') AND `trash` = 0";
	$res = doSQL($sql);
    if ($res['num']>0):
        foreach ($res['set'] AS $rsk => $rsv):
            $used[] = $rsv['mid'];
            $usetype[] = 'menu';
        endforeach;
    endif;
    
	// stylesheets pruefen
	$sql = "SELECT `id` FROM `stylesheets` WHERE `stylesheet` LIKE '%" . $file . "%'";
	$res = doSQL($sql);
    if ($res['num']>0):
        foreach ($res['set'] AS $rsk => $rsv):
            $used[] = $rsv['id'];
            $usetype[] = 'style';
        endforeach;
    endif;

    // affected contents prüfen
    $moduleusage_sql = "SELECT `affectedcontent` FROM `modules` WHERE `affectedcontent` != '' && `affectedcontent` IS NOT NULL";
    $moduleusage_res = doSQL($moduleusage_sql);
    if ($moduleusage_res['num']>0) {
        foreach ($moduleusage_res['set'] AS $murk => $murv) {
            $grepdata = unserializeBroken($murv['affectedcontent']);
            foreach ($grepdata AS $table => $fieldnames) {
                $fileval_sql = array();
                foreach ($fieldnames AS $fieldname) {
                    $fileval_sql[] = " `".$fieldname."` LIKE '%".escapeSQL($file)."%' ";
                }
                $filemod_sql = "SELECT * FROM `".$table."` WHERE (".implode(" OR ", $fileval_sql).")";
                $filemod_num = getNumSQL($filemod_sql);
                if ($filemod_num>0) {
                    $used[] = $table;
                    $usetype[] = 'modules';
                }
            }
        }
    }
    
	if(is_array($used) && count($used)>0):
		return true;
	else:
		return false;
	endif;
	}
endif; // fileUsage

// check allowed dirs from user rights
if (str_replace("media/".$mediafolder,"",$_SESSION['wspvars']['rights']['imagesfolder'])!=$_SESSION['wspvars']['rights']['imagesfolder']):
	$allowedtopdir = str_replace("//","/",str_replace("//", "/", str_replace("media/".$mediafolder, "", $_SESSION['wspvars']['rights']['imagesfolder'])));
else:
	$allowedtopdir = "/";
endif; 

$path = checkParamVar('path', $allowedtopdir);
if ($path == "/"):
	$path = str_replace("//", "/", str_replace("//", "/", "/".$allowedtopdir));
endif;

if ($allowedtopdir!="" && $extern!=1) { if (str_replace($allowedtopdir, "", $path)==$path) { $path = str_replace("//", "/", str_replace("//", "/", "/".$allowedtopdir)); }} 

// define folders, that should exist
if (isset($requiredstructure) && is_array($requiredstructure)) {
    // do ftp connect
    $ftp = doFTP();
    foreach ($requiredstructure AS $csk => $csv) {
        if (!(is_dir(str_replace("//","/",str_replace("//","/",$_SERVER['DOCUMENT_ROOT']."/".$csv."/"))))) {
			if ($ftp) {
                ftp_mkdir($ftp, str_replace("//","/",$_SESSION['wspvars']['ftpbasedir'].$csv)); 
            } else {
				mkdir(str_replace("//","/",str_replace("//","/",$_SERVER['DOCUMENT_ROOT']."/".$csv."/")));
			}
        }
    }
    if ($ftp) { ftp_close($ftp); }
}

$fullmediastructure = array('/media/'.$mediafolder.'/' => array());
$fullmediatmp = getDirList('/media/'.$mediafolder, 1);
$fsizes = array('Byte', 'KB', 'MB', 'GB', 'TB');
foreach ($fullmediatmp AS $fmkey => $fmvalue):
	$fullmediastructure[trim($fmvalue."/")] = array();
endforeach;
unset ($fullmediatmp);

if (isset($_REQUEST['op']) && $_REQUEST['op']=='readstructure'):
	$lastcheck = time();
	// resetting all folders	
	$sql = "DELETE FROM `wspmedia` WHERE `mediatype` = '".escapeSQL($mediafolder)."' AND `filename` = ''";
	$res = doSQL($sql);
    foreach ($fullmediastructure AS $fmkey => $fmvalue) {
		$d = dir(str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$fmkey)));
		// adding folders to db
		$sql = "INSERT INTO `wspmedia` SET `mediatype` = '".escapeSQL($mediafolder)."', `mediafolder` = '".escapeSQL(trim($fmkey))."', `filefolder` = '".escapeSQL(trim(str_replace("//","/",str_replace("//","/",str_replace("/media/".$mediafolder."/","/",$fmkey)))))."', `filename` = '', `filetype` = '', `filekey` = '', `filedata` = '', `filesize` = 0, `filedate` = 0, `thumb` = 0, `preview` = 0, `original` = 0, `embed` = 0, `lastchange` = ".$lastcheck;
		$res = doSQL($sql);
		if (!$res['res']) { var_export($res); }
		// adding files to db
		while (false !== ($entry = $d->read())) {
			if ((substr($entry, 0, 1)!='.') && (is_file(str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$fmkey.'/'.$entry)))) && $entry!='index.php') {
				$thisimgdata = @getimagesize(str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$fmkey.'/'.$entry)));
				$thisfiledata = @stat(str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$fmkey.'/'.$entry)));
				
				if (intval($thisfiledata[7]) > 0) {
					$size = (!empty($thisimgdata) && intval($thisimgdata[0])>0) ? (intval($thisimgdata[0]).' x '.intval($thisimgdata[1])) : '';
					$mytype = substr($entry,strrpos($entry, ".")+1);
					
					$checkfthumb = str_replace("//", "/", str_replace("/media/".$mediafolder."/", "/media/".$mediafolder."/thumbs/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT'].$fmkey.'/'.$entry)));
					if (@is_file(str_replace(".".$mytype, ".jpg", $checkfthumb))) {
						$thumbnail = 1;
					} else if (@is_file(str_replace(".".$mytype, ".jpeg", $checkfthumb))) {
						$thumbnail = 4;
					} else if (@is_file(str_replace(".".$mytype, ".png", $checkfthumb))) {
						$thumbnail = 2;
					} else if (@is_file(str_replace(".".$mytype, ".gif", $checkfthumb))) {
						$thumbnail = 3;
					} else {
						$thumbnail = 0;
					}
					
					$checkfpreview = str_replace("//", "/", str_replace("/media/".$mediafolder."/", "/media/".$mediafolder."/preview/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT'].$fmkey.'/'.$entry)));
					if (@is_file(str_replace(".".$mytype, ".jpg", $checkfthumb))):
						$preview = 1;
					elseif (@is_file(str_replace(".".$mytype, ".jpeg", $checkfthumb))):
						$preview = 4;
					elseif (@is_file(str_replace(".".$mytype, ".png", $checkfthumb))):
						$preview = 2;
					elseif (@is_file(str_replace(".".$mytype, ".gif", $checkfthumb))):
						$preview = 3;
					else:
						$preview = 0;
					endif;
					
					$checkfthumb = str_replace("//", "/", str_replace("/media/".$mediafolder."/", "/media/".$mediafolder."/originals/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT'].$fmkey.'/'.$entry)));
					if (@is_file(str_replace(".".$mytype, ".jpg", $checkfthumb))):
						$original = 1;
					elseif (@is_file(str_replace(".".$mytype, ".jpeg", $checkfthumb))):
						$original = 4;
					elseif (@is_file(str_replace(".".$mytype, ".png", $checkfthumb))):
						$original = 2;
					elseif (@is_file(str_replace(".".$mytype, ".gif", $checkfthumb))):
						$original = 3;
					else:
						$original = 0;
					endif;
					
					if (fileUsage($_SERVER['DOCUMENT_ROOT'].$fmkey, trim(str_replace("//","/",str_replace("//","/",str_replace("/media/".$mediafolder."/","/",$fmkey."/".$entry)))))):
						$inuse = time();
					else:
						$inuse = 0;
					endif;
					
					$filesize = (intval($thisfiledata[7])>0) ? intval($thisfiledata[7]) : 0;
					$lastchange = (intval($thisfiledata[9])>0) ? intval($thisfiledata[9]) : 0;
					
					$filedata = array(
						'size' => $size,
						'filesize' => $filesize,
						'lastchange' => $lastchange,
						'md5key' => md5(str_replace("//", "/", trim($fmkey)."/".trim($entry)))
					);
					
					$e_sql = "SELECT `lastchange` FROM `wspmedia` WHERE `filekey` = '".md5(str_replace("//", "/", trim($fmkey)."/".trim($entry)))."'";
					$e_res = doSQL($e_sql);
					if ($e_res['num']==0) {
						$sql = "INSERT INTO `wspmedia` SET `mediatype` = '".escapeSQL($mediafolder)."', `mediafolder` = '".escapeSQL(trim($fmkey))."', `filefolder` = '".escapeSQL(trim(str_replace("//","/",str_replace("//","/",str_replace("/media/".$mediafolder."/","/",$fmkey)))))."', `filename` = '".escapeSQL(trim($entry))."', `filetype` = '".$mytype."', `filekey` = '".md5(str_replace("//", "/", trim($fmkey)."/".trim($entry)))."', `filedata` = '".escapeSQL(serialize($filedata))."', `filesize` = ".intval($filesize).", `filedate` = ".intval($lastchange).", `thumb` = ".intval($thumbnail).", `preview` = ".intval($preview).", `original` = ".intval($original).", `embed` = ".$inuse.", `lastchange` = ".intval($lastcheck);
					} else {
						$sql = "UPDATE `wspmedia` SET `filedata` = '".escapeSQL(serialize($filedata))."', `thumb` = ".intval($thumbnail).", `preview` = ".intval($preview).", `original` = ".intval($original).", `embed` = ".intval($inuse).", `lastchange` = ".intval($lastcheck)." WHERE `filekey` = '".md5(str_replace("//", "/", trim($fmkey)."/".trim($entry)))."'";						
					}
					$res = doSQL($sql);
					// unsetting file facts
					unset($size);
					unset($filedata);
					unset($thisimgdata);	
					unset($thisfiledata);
				} 
				else {
					@unlink(str_replace("//", "/", str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$fmkey."/".$entry))));
					addWSPMsg('errormsg', sprintf(
						returnIntLang('Could not fetch data for "%s". File was removed.'), 
						str_replace("//", "/", str_replace("//", "/", $fmkey.'/'.$entry))) . '<br />'
					);
				}
			}
		}
		$d->close();
	}
	// removing older entries
	$sql = "DELETE FROM `wspmedia` WHERE `mediatype` = '".escapeSQL($mediafolder)."' AND `lastchange` < ".intval($lastcheck-10);
	$res = doSQL($sql);
	if ($res['num']>0) { 
		addWSPMsg('resultmsg', sprintf(
			returnIntLang('Removed %s outdated files with mediatype "%s" from database'), 
			$res['num'],
			$mediafolder)
		);
	}
endif;

if ($extern==1):
	include ($_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$_SESSION['wspvars']['wspbasedir']."/data/include/headerempty.inc.php");
else:
	require ("./data/include/header.inc.php");
	require ("./data/include/wspmenu.inc.php");
endif;

$wspBase = (new WSPBase());

$basedisplay = $wspBase->getWSPVars('displaymedia');
$showpreview = (bool) $wspBase->getWSPVars('medialistpreview');

$prescale = str_replace(" ", "", trim(doResultSQL("SELECT `varvalue` FROM `wspproperties` WHERE `varname` = 'autoscalepreselect'")));
if($prescale=="" || $prescale=="0"): $prescale = "1800x1800"; endif;
$pdfscaleprev=""; if($pdfscaleprev=="" || $pdfscaleprev=="0"): $pdfscaleprev = trim(doResultSQL("SELECT `varvalue` FROM `wspproperties` WHERE `varname` = 'pdfscalepreview'")); endif;
if($pdfscaleprev=="" || $pdfscaleprev=="0"): $pdfscaleprev = "1050x1485"; endif;
$thumbsize = trim(doResultSQL("SELECT `varvalue` FROM `wspproperties` WHERE `varname` = 'thumbsize'"));
if($thumbsize=="" || $thumbsize=="0"): $thumbsize = "500x500"; endif;

?>
<div id="contentholder">
	<?php 

	var_export($basedisplay); echo ' ; ';
	var_export($showpreview); echo ' ; ';
	var_export($prescale); echo ' ; ';
	var_export($pdfscaleprev); echo ' ; ';
	var_export($thumbsize); echo '<hr />';
	
	if ($extern!='1') {
		echo "<fieldset class='text'><h1>".returnIntLang('media '.$mediafolder.' headline')."</h1></fieldset>\n";
	} ?>
	<script src="/<?php echo $_SESSION['wspvars']['wspbasedir']; ?>/data/script/filemanagement/fileuploader.js" type="text/javascript"></script>
	<script>
	
	function delFile(fileFieldId) {
		if(confirm('<?php echo returnIntLang('msgbox really delete file', false); ?>')) {
			deleteFile(fileFieldId, document.getElementById('frommediafolder').value + document.getElementById('uploadpath').value, document.getElementById('fileimg' + fileFieldId).title);
			}
		}
	
	function createUploader(uid, onComplete = function () {}) {
		var uploadtarget = document.getElementById('uploadtarget_' + uid).value;
		var setautoscale = document.getElementById('autoscale')?.value ?? '1600x900';
		var setthumbsize = document.getElementById('thumbsize')?.value ?? '300';
		var uploader = new qq.FileUploader({
			element: document.getElementById('uploader_' + uid),
			listElement: document.getElementById('uploaditems_' + uid),
			// url of the server-side upload script, should be on the same domain
			action: '/<?php echo $_SESSION['wspvars']['wspbasedir'] ?>/uploadmedia.php',
			template: '<div class="qq-uploader">' + 
				'<div class="qq-upload-drop-area"><span><?php echo returnIntLang('media upload drop files here', false); //' ?></span></div>' +
				'<div class="qq-upload-button"><?php echo returnIntLang('media upload drop or select files here', false); //' ?></div>' +
				'<ul class="qq-upload-list"></ul>' + 
				'</div>',
			fileTemplate: '<li>' +
				'<div class="filegrabber"><?php echo returnIntLang("media uploader upload", false); ?></div>' +
				'<div class="qq-upload-spinner"></div>' +
				'<div class="qq-upload-file"></div>' +
				'<div class="qq-upload-size"></div>' +
				'<a class="qq-upload-cancel" href="#"><?php echo returnIntLang("media cancel upload", false); ?></a>' +
				'</li>',        
	        classes: {
	            // used to get elements from templates
	            button: 'qq-upload-button',
	            drop: 'qq-upload-drop-area',
	            dropActive: 'qq-upload-drop-area-active',
	            list: 'qq-upload-list',
	            file: 'qq-upload-file',
	            spinner: 'qq-upload-spinner',
	            size: 'qq-upload-size',
	            cancel: 'qq-upload-cancel',
	            // added to list item when upload completes
	            // used in css to hide progress spinner
	            success: 'qq-upload-success',
	            fail: 'qq-upload-fail'
	            },
			// additional data to send, name-value pairs
			params: {
		    	prescale: setautoscale,
		    	thumbsize: setthumbsize,
		    	targetfolder: uploadtarget,
		    	mediafolder: '<?php echo $mediafolder; ?>',
		    	},
			onComplete: onComplete,
			minSizeLimit: 0, // min size
			debug: true
           });
       }
	
	function showUpload(fkid) {
		if ($("#btn_upload_" + fkid).hasClass('orange')) {
			$("li.upload.shown").removeClass('shown');
			$(".uploadbutton").addClass('orange');
			$("#upload_" + fkid).addClass('shown');
			$("#btn_upload_" + fkid).toggleClass('orange', 1);
			createUploader(fkid);
			document.getElementById('activeupload').value = fkid;
			}
		else {
			$("#upload_" + fkid).removeClass('shown');
			$("#btn_upload_" + fkid).toggleClass('orange', 1);
			document.getElementById('activeupload').value = fkid;
			}
		}
	
	function updateUpload(fkid) {
		if (fkid!='') { createUploader(fkid); }
		}
	
	function setDisplayList(displayValue) {
		document.getElementById('displaylist_list').setAttribute('class', 'bubblemessage orange');
		document.getElementById('displaylist_box').setAttribute('class', 'bubblemessage orange');
		document.getElementById('displaylist_tinybox').setAttribute('class', 'bubblemessage orange');
		document.getElementById('displaylist_' + displayValue).setAttribute('class', 'bubblemessage');
		$('.' + document.getElementById('displaylist').value).removeClass(document.getElementById('displaylist').value).addClass(displayValue);
		document.getElementById('displaylist').value = displayValue;
		}
		
    function setSortList(sortValue) {
        document.getElementById('sortlist_name').setAttribute('class', 'bubblemessage orange');
        document.getElementById('sortlist_date').setAttribute('class', 'bubblemessage orange');
        document.getElementById('sortlist_size').setAttribute('class', 'bubblemessage orange');
        document.getElementById('sortlist_' + sortValue).setAttribute('class', 'bubblemessage');
        document.getElementById('sortlist').value = sortValue;
        setSearchList(document.getElementById('searchlist').value);
        var openFolders = document.getElementById('activefolder').value;
        if ($.trim(openFolders)!='') {
            var Folders = openFolders.split(';');
            for (f=0; f<Folders.length; f++) {
                updateSortList(Folders[f]);
            }
        }
    }
	
    function updateSortList(fkid) {
        var displaylist = document.getElementById('displaylist').value;
        var sortlist = document.getElementById('sortlist').value;
        $.post("api/ajax.returnmediafilelist.php", { 'fkid': fkid, 'display': displaylist, 'sort': sortlist})
            .done (function(data) {
            $('#files_' + fkid).html(data);
        });
    }
	
	function setSearchList(searchValue) {
		if ($.trim(searchValue).length>2) {
			var displaylist = document.getElementById('displaylist').value;
			var sortlist = document.getElementById('sortlist').value;
			$.post("api/ajax.returnmediasearch.php", { 'search': $.trim(searchValue), 'display': displaylist, 'sort': sortlist})
				.done (function(data) {
					$('#filesearch').css('display', 'block');
					$('#filesearch').html(data);
					})
			}
		else {
			$('#filesearch').css('display', 'none');
			}
		}
	
	function showDetails(fileID) {
		document.getElementById('detailfilename').value = fileID;
		document.getElementById('viewfile').submit();
		}
	
	function setFileDesc(fileFieldId) {
		document.getElementById('savefiledesc').value = $('#'+fileFieldId+'_descname').text();
		const editor = document.createElement('input');
		editor.type = 'text';
		editor.name = 'newfiledesc';
		editor.id = fileFieldId + '_newfiledesc';
		editor.value = document.getElementById('savefiledesc').value;
		document.getElementById(fileFieldId + '_descname').replaceChildren(editor);
		document.getElementById(fileFieldId+'_newfiledesc').focus();
		}
	
	function setNewFileDesc(fileFieldId) {
		var newdesc = document.getElementById(fileFieldId+'_newfiledesc').value;
		var olddesc = document.getElementById('savefiledesc').value;
		if ($.trim(fileFieldId)!="") {
			$.post("api/ajax.setnewfiledesc.php", { 'fileid': $.trim(fileFieldId), 'newdesc': newdesc, 'olddesc': olddesc})
				.done (function(data) {
					$('#'+fileFieldId+'_descname').html(data);
					})
			}
		else {
			$('#'+fileFieldId+'_descname').html(olddesc);
			}
		}
	
	function changeFileName(fileFieldId, fieldType) {
		document.getElementById('changefile').style.display = 'block';
		document.getElementById('fieldset_options').style.display = 'none';
		document.getElementById('newfilename').value = document.getElementById('fileimg' + fileFieldId).value.substr(0,(document.getElementById('fileimg' + fileFieldId).value.length)-(fieldType.length + 1));
		document.getElementById('showrenamefile').innerHTML = document.getElementById('fileimg' + fileFieldId).value;
		document.getElementById('showrenamefileend').innerHTML = '.' + fieldType;
		document.getElementById('changerenfilepath').value=document.getElementById('frommediafolder').value + document.getElementById('uploadpath').value;
		document.getElementById('changeoldfilename').value=document.getElementById('fileimg' + fileFieldId).value;
		document.getElementById('fileid').value=fileFieldId;
	}
	
	function setNewFileName(fileFieldId) {
		saveNewFileName(document.getElementById('newfilename').value, fileFieldId, document.getElementById('frommediafolder').value + document.getElementById('uploadpath').value, document.getElementById('fileimg' + fileFieldId).title);
	}

	function delItemNode(fileLiId) {
		var n=document.getElementById(fileLiId).parentNode;
		for(k=0;k<n.childNodes.length;k++) {
			if(n.childNodes[k].id == fileLiId) {
				n.removeChild(n.childNodes[k]);
			}
		}
		document.getElementById('rebuildpath').value = document.getElementById('uploadpath').value;
		document.getElementById('rebuild').submit();
	}
	
    function optionDeleteDir(fkid) {
        $.post("api/ajax.returnmediafilelist.php", { 'fkid': fkid, 'stat': 'countdelete'}).done (function(data) {
            if (parseInt(data)==0 && fkid!=0) {
                $('#btn_del_' + fkid).show();
            }
        });
    }
        
	function showFiles(fkid) {
		var displaylist = document.getElementById('displaylist').value;
		var sortlist = document.getElementById('sortlist').value;
		if ($('#btn_open_' + fkid).hasClass('orange')) {
			$.post("api/ajax.returnmediafilelist.php", { 'fkid': fkid, 'display': displaylist, 'sort': sortlist})
				.done (function(data) {
					$('#files_' + fkid).html(data);
					$('#btn_open_' + fkid).removeClass('orange');
					$('#files_' + fkid).show('blind', 400);
					});
			updateOpenClose(fkid, 'add');
			}
		else {
			$('#files_' + fkid).hide('blind', 400);
			$('#btn_open_' + fkid).addClass('orange');
			$('#files_' + fkid).html('');
			updateOpenClose(fkid, 'del');
			}
		}
	
	function updateOpenClose(fkid, fkaction) {
		var openFolders = document.getElementById('activefolder').value;
		if ($.trim(openFolders)!='') {
			if (fkaction=='add') {
				document.getElementById('activefolder').value = openFolders + ';' + $.trim(fkid);
				}
			else if (fkaction=='del') {
				var Folders = openFolders.split(';');
				var oFolder = new Array();
				for (f=0; f<Folders.length; f++) {
					if (Folders[f]!=fkid) {
						oFolder.push(Folders[f]);
						}
					}
				if (oFolder.length>0) {
					document.getElementById('activefolder').value = oFolder.join(';');
					}
				else {
					document.getElementById('activefolder').value = '';
					}
				}
			}
		else if (fkaction=='add') {
			document.getElementById('activefolder').value = $.trim(fkid);
			}
		}
	
	function showCreateDir(fkid) {
		if ($("#btn_createdir_" + fkid).hasClass('orange')) {
			$("li.createdir.shown").removeClass('shown');
			$(".createdirbutton").addClass('orange');
			$("#createsubdir_" + fkid).show('blind', 400);
			$("#createsubdir_" + fkid).toggleClass('shown', 1);
			$("#btn_createdir_" + fkid).toggleClass('orange', 1);
			}
		else {
			$("#createsubdir_" + fkid).hide('blind', 400);
			$("#createsubdir_" + fkid).toggleClass('shown', 1);
			$("#btn_createdir_" + fkid).toggleClass('orange', 1);
			}		
		}
		
	function createNewDir(fkid) {
		var subdirto = document.getElementById('subdirname_'+ fkid).value;
		var newdirname = document.getElementById('newdirname_'+ fkid).value;
		if ($.trim(subdirto)!="" && $.trim(newdirname)!="") {
			$.post("api/ajax.createnewdir.php", { 'subdirto': subdirto, 'newdirname': newdirname, 'mediatype': '<?php echo $mediafolder; ?>'})
				.done(function(data) {
					if(data==true || data=='1') {
						document.location.reload();
						}
					else {
						console.info(data);
						alert('media error creating dir');
						}
					})
			}
		}

	function confirmDeleteDir(fkid) {
		if ($.trim(fkid)!="") {
			$.post("api/ajax.deletedir.php", { 'dirid': $.trim(fkid) } )
				.done (function(data) {
					var returnData = JSON.parse(data);
					if(returnData['success']) {
						$('#files_'+returnData.id).hide();
						$('#folder_'+returnData.id).fadeOut(500, function() {
							$('#folder_'+returnData.id).remove();
							$('#uploadholder_'+returnData.id).remove();
							$('#uploaditems_'+returnData.id).remove();
							$('#createsubdir_'+returnData.id).remove();
							$('#files_'+returnData.id).remove();
							});
						}
					else {
						alert (returnData['msg']);
						}
					});
			}
		}

	function confirmDeleteFile(fileFieldId) {
		if (fileFieldId!="") {
			$.post("api/ajax.deletefile.php", { 'fileid': fileFieldId } )
				.done (function(data) {
					var returnData = JSON.parse(data);
					if(returnData['success']) {
						$('#'+returnData['removedfile']).hide('puff');
					} else {
						alert(returnData['msg']);
						}
					});
			}
		}
		
	</script>
	<input type="_hidden" id="displaylist" value="<?php echo $basedisplay; ?>" />
	<input type="_hidden" id="activefolder" value="" placeholder="activefolder" />
	<input type="_hidden" id="activeupload" value="" placeholder="activeupload" />
	<input type="_hidden" id="activelist" value="/media/<?php echo $mediafolder; ?>/" />
		<div class="row">
			<div class="col-8">
				<div class="card">
					<div class="card-header">
						<strong><?php echo returnIntLang('media uploadprefs', true); ?></strong>
					</div>
					<?php
					
					$autoscale = false;
				    $thumbsize = false;
					
					?>
					<div class="card-body" id="mediaprefs">
						<div class="row">
							<div class="col">
								<label class="d-inline">
									<?php echo returnIntLang('media autoscale', true); ?>
									<div class="input-group">
										<input id="autoscale" name="autoscale" onchange="updateUpload(document.getElementById('activeupload').value);" value="<?php echo $prescale; ?>" class="form-control" />
										<div class="input-group-append">
											<span class="input-group-text" id="basic-addon2">px x px</span>
										</div>
									</div>
								</label>
							</div>
							<?php if ($_SESSION['wspvars']['upload']['thumbs'] ?? false) { ?>
								<div class="col">
									<label class="d-inline">
										<?php echo returnIntLang('media preview size', true); ?>
										<div class="input-group">
											<input id="autoscale" name="autoscale" onchange="updateUpload(document.getElementById('activeupload').value);" value="<?php echo $prescale; ?>" class="form-control" />
											<div class="input-group-append">
												<span class="input-group-text" id="basic-addon2">px x px</span>
											</div>
										</div>
									</label>
								</div>
							<?php } ?>
							<?php if ($_SESSION['wspvars']['upload']['thumbs'] ?? false) { ?>
								<div class="col">
									<label class="d-inline">
										<?php echo returnIntLang('media thumbnail size', true); ?>
										<div class="input-group">
											<input id="thumbsize" name="thumbsize" onchange="updateUpload(document.getElementById('activeupload').value);" value="<?php echo $thumbsize; ?>" class="form-control" />
											<div class="input-group-append">
												<span class="input-group-text" id="basic-addon2">px</span>
											</div>
										</div>
									</label>
								</div>
							<?php $thumbsize = true; } ?>
						</div>
					</div>
				</div>
			</div>
			<div class="col-4">
				<div class="card">
					<div class="card-header">
						<strong><?php echo returnIntLang('media displayprefs', true); ?></strong>
					</div>
					<div class="card-body" id="displayprefs">
						<div class="row">
							<div class="col-12">
								<div class="custom-control custom-switch">
									<input type="checkbox" class="custom-control-input" id="mediatable-view" role="switch" aria-controls="mediatable">
									<label class="custom-control-label" for="mediatable-view">Tabellenansicht</label>
								</div>
							</div>
							<div class="col-12">
								<div class="custom-control custom-switch">
									<input type="checkbox" checked class="custom-control-input" id="preview-view" role="switch" aria-controls="mediatable">
									<label class="custom-control-label" for="preview-view">Vorschaubild</label>
								</div>
							</div>
							<div class="col-12 mt-2">
								<div id="mediatable-sort" class="btn-group btn-group-sm" role="group" aria-label="Dateiliste sortieren">
									<button type="button" class="btn btn-outline-secondary" data-sort-column="2" aria-controls="mediatable" aria-pressed="false">Name<span></span></button>
									<button type="button" class="btn btn-outline-secondary" data-sort-column="3" aria-controls="mediatable" aria-pressed="false">Gr&ouml;&szlig;e<span></span></button>
									<button type="button" class="btn btn-outline-secondary" data-sort-column="4" aria-controls="mediatable" aria-pressed="false">Datum<span></span></button>
								</div>
							</div>
						</div>
					</div>
				</div>
				
			</div>
		</div>

	<?php

    if(array_key_exists('wspvars', $_SESSION) && array_key_exists('upload', $_SESSION['wspvars']) && ((array_key_exists('scale', $_SESSION['wspvars']['upload']) && $_SESSION['wspvars']['upload']['scale']) || (array_key_exists('thumbs', $_SESSION['wspvars']['upload']) && $_SESSION['wspvars']['upload']['thumbs']) || (array_key_exists('preview', $_SESSION['wspvars']['upload']) && $_SESSION['wspvars']['upload']['preview']))): ?>
		<fieldset id="uploadprefs">
			<table class="tablelist">
				<tr>
					<?php 
                    
                    if(array_key_exists('wspvars', $_SESSION) && array_key_exists('upload', $_SESSION['wspvars']) && ((array_key_exists('scale', $_SESSION['wspvars']['upload']) && $_SESSION['wspvars']['upload']['scale']))): ?>
					<td class="tablecell two"><input id="autoscale" name="autoscale" onchange="updateUpload(document.getElementById('activeupload').value);" value="<?php echo $prescale; ?>" style="width: 10em;" /> PX x PX</td>
					<?php 
                    
                    $autoscale = true;
                    endif; ?>
                    
					<?php if(array_key_exists('wspvars', $_SESSION) && array_key_exists('upload', $_SESSION['wspvars']) && ((array_key_exists('preview', $_SESSION['wspvars']['upload']) && $_SESSION['wspvars']['upload']['preview']))): ?>
					<td class="tablecell two"><?php echo returnIntLang('media preview size', true); ?></td>
					<td class="tablecell two"><input  id="autoscale" name="autoscale" onchange="updateUpload(document.getElementById('activeupload').value);" value="<?php echo $prescale; ?>" style="width: 10em;" /> PX x PX</td>
					<?php 
                    
                    $preview = true;
                    endif; ?>
                    
					<?php if(array_key_exists('wspvars', $_SESSION) && array_key_exists('upload', $_SESSION['wspvars']) && ((array_key_exists('thumbs', $_SESSION['wspvars']['upload']) && $_SESSION['wspvars']['upload']['thumbs']))): ?>
					<td class="tablecell two"><?php echo returnIntLang('media thumbnail size', true); ?></td>
					<td class="tablecell two">max. <input  id="thumbsize" name="thumbsize" onchange="updateUpload(document.getElementById('activeupload').value);" value="<?php echo $thumbsize; ?>" style="width: 10em;" /> PX</td>
					<?php 
                    
                    $thumbsize = true;
                    endif; ?>
				</tr>
			</table>
		</fieldset>
    <?php endif;
	
	if ($autoscale === false) { echo "<input type='hidden' id='autoscale' name='autoscale' value='5000x5000' />"; }
	if ($thumbsize === false) { echo "<input type='hidden' id='thumbsize' name='thumbsize' value='500x500' />"; } 
	
	?>
	<input type="_hidden" name="savefiledesc" id="savefiledesc" value="" />
	<form name="viewfile" id="viewfile" action="<?php echo "/".$_SESSION['wspvars']['wspbasedir']."/mediadetails.php"; ?>" method="post" enctype="multipart/form-data">
		<input type="_hidden" name="showfile" id="detailfilename" value="" />
		<input type="_hidden" name="medialoc" id="detailmedialoc" value="<?php echo $_SERVER['PHP_SELF']; ?>" />
		<input type="_hidden" name="media_folder" id="media_folder" value="<?php echo "/media/" . $mediafolder ?>" />
	</form>
	
	<?php if ($extern!=1): ?>
	<script type="text/javascript" language="javascript" charset="utf-8">
	
	$(document).ready(function(){
		$( ".dropable" ).sortable({placeholder: "ui-state-highlight", connectWith: ".dropable", handle: '.movehandle', receive: function (event, ui) { 
		$.post("api/ajax.dragdropmediafile.php", {'base': '<?php echo "/media/".$mediafolder."/"; ?>', 'fkey': ui.item.attr('id'), 'target': $(this).attr('folder'), 'copykey': document.getElementById('keypress').value})
			.done (function(data) {
				if ($.trim(data)!='') { alert(data); }
				var openFolders = document.getElementById('activefolder').value;
				if ($.trim(openFolders)!='') {
					var Folders = openFolders.split(';');
					for (f=0; f<Folders.length; f++) {
						updateSortList(Folders[f]);
						}
					}
				});
     		}}); $( ".movehandle" ).disableSelection();
		});
	
	</script>
	<?php endif; 
	
	$mediaListFolder = '/media/' . $mediafolder . '/' . trim($path, '/');

	?>
	<p id="mediatable-error" role="status" hidden></p>
	<div class="modal fade" id="mediatable-upload" tabindex="-1" aria-labelledby="mediatable-upload-title" aria-hidden="true">
		<div class="modal-dialog modal-dialog-scrollable">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="mediatable-upload-title">Datei hinzuf&uuml;gen</h5>
					<button type="button" class="close" data-dismiss="modal" aria-label="Schlie&szlig;en">
						<span aria-hidden="true">&times;</span>
					</button>
				</div>
				<div class="modal-body">
					<input type="hidden" id="uploadtarget_mediatable">
					<div id="uploader_mediatable"></div>
					<ul id="uploaditems_mediatable" class="qq-upload-list"></ul>
				</div>
			</div>
		</div>
	</div>
	<div class="modal fade" id="mediatable-add-folder" tabindex="-1" aria-labelledby="mediatable-add-folder-title" aria-hidden="true">
		<div class="modal-dialog">
			<form class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="mediatable-add-folder-title">Ordner hinzuf&uuml;gen</h5>
					<button type="button" class="close" data-dismiss="modal" aria-label="Schlie&szlig;en">
						<span aria-hidden="true">&times;</span>
					</button>
				</div>
				<div class="modal-body">
					<label for="mediatable-folder-name">Ordnername</label>
					<input type="text" id="mediatable-folder-name" class="form-control" required>
					<p id="mediatable-folder-error" class="text-danger mt-2 mb-0" role="alert" hidden></p>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-dismiss="modal">Abbrechen</button>
					<button type="submit" class="btn btn-primary">Ordner anlegen</button>
				</div>
			</form>
		</div>
	</div>
	<div class="modal fade" id="mediatable-details" tabindex="-1" aria-labelledby="mediatable-details-title" aria-hidden="true">
		<div class="modal-dialog modal-lg modal-dialog-scrollable">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title text-break" id="mediatable-details-title"></h5>
					<button type="button" class="close" data-dismiss="modal" aria-label="Schlie&szlig;en">
						<span aria-hidden="true">&times;</span>
					</button>
				</div>
				<div class="modal-body" aria-live="polite"></div>
			</div>
		</div>
	</div>
	<style>
		#mediatable.mediablocks[data-sort-column]:not([data-sort-column="2"]) td.name:not(.media-action-label),
		#mediatable.mediablocks:not([data-sort-column="3"]) td.size,
		#mediatable.mediablocks:not([data-sort-column="4"]) td.modified,
		#mediatable.mediablocks td.media-action-label ~ td.size,
		#mediatable.mediablocks td.media-action-label ~ td.modified {
			display: none;
		}
	</style>
	<table id="mediatable" class="mediablocks" data-folder="<?php echo htmlspecialchars($mediaListFolder, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
		<thead class="d-none">
			<tr>
				<th>Ordner</th>
				<th>Vorschau</th>
				<th>Name</th>
				<th>Größe</th>
				<th>Datum</th>
			</tr>
		</thead>
		<tbody></tbody>
	</table>

<script>
const mediaTable = $('#mediatable');
const mediaTableError = $('#mediatable-error');

$('#mediatable-view').on('change', function () {
	mediaTable.toggleClass('mediablocks', !this.checked).toggleClass('mediatable', this.checked);
}).triggerHandler('change');

let currentMediaFolder = mediaTable.attr('data-folder');
let requestedMediaFolder = currentMediaFolder;
const mediaUpload = $('#mediatable-upload');
mediaUpload.on('shown.bs.modal', function () {
	this.querySelector('input[type="file"]')?.focus();
});
const mediaUploadTarget = document.getElementById('uploadtarget_mediatable');
const mediaFolderModal = $('#mediatable-add-folder');
const mediaFolderName = $('#mediatable-folder-name');
const mediaFolderError = $('#mediatable-folder-error');
const mediaFolderSubmit = mediaFolderModal.find('button[type=submit]');
let mediaFolderTarget;
mediaFolderModal.on('shown.bs.modal', () => mediaFolderName.trigger('focus'));
mediaFolderModal.on('hide.bs.modal', function (event) {
	if (mediaFolderSubmit.prop('disabled')) {
		event.preventDefault();
	}
});
function addMediaMetadataButton(cell, _value, entry) {
	if (entry.action || entry.type === 0 || !cell.textContent.trim()) {
		return;
	}
	const button = document.createElement('button');
	button.type = 'button';
	const actionClass = entry.isFolder ? 'media-folder-open' : 'media-file-open';
	button.className = actionClass + ' btn text-truncate font-normalize w-100 d-block';
	button.textContent = cell.textContent;
	button.setAttribute('aria-label', entry.name + ': ' + button.textContent);
	cell.replaceChildren(button);
}

const mediaDataTable = mediaTable.DataTable({
	language: {
		url: './assets/js/datatables.de-DE.json',
		lengthMenu: '_MENU_ Elemente anzeigen'
	},
	lengthMenu: [24, 48, 72, 96, 120],
	ajax: function (_request, callback) {
		mediaTableError.prop('hidden', true);
		const folder = requestedMediaFolder;
		return $.getJSON(
                'api/ajax.listmediafolder.php',
                { folder: folder }
            ).done(function (listing) {
				if (Array.isArray(listing.folder) && Array.isArray(listing.files)) {
					currentMediaFolder = folder.replace(/\/+$/, '');
					const rows = [
						{ name: 'Ordner hinzufügen', action: 'add-folder', sortGroup: 1, size: null, modified: null },
						...listing.folder.map(entry => ({ ...entry, isFolder: true, sortGroup: 2 })),
						{ name: 'Datei hinzufügen', action: 'add-file', sortGroup: 3, size: null, modified: null },
						...listing.files.map(entry => ({ ...entry, sortGroup: 4 }))
					];
					if (listing.parent) {
						rows.unshift({
							type: 0,
							sortGroup: 0,
							name: 'Nach oben',
							target: listing.parent,
							size: null,
							modified: null
						});
					}
					callback({ data: rows });
				} else {
					showMediaListError();
				}
			}).fail(function (_xhr, status) {
				if (status !== 'abort') {
					showMediaListError();
				}
			});

		function showMediaListError() {
			mediaTableError.text('Der Medienordner konnte nicht geladen werden.').prop('hidden', false);
			callback({ data: [] });
		}
	},
	columns: [
		{ data: 'sortGroup', className: 'type', visible: false, searchable: false },
		{
			data: 'preview',
			defaultContent: '',
			className: 'preview media-preview',
			orderable: false,
			searchable: false,
			render: () => '',
			createdCell: function (cell, preview, entry) {
				cell.title = entry.name;
				const icon = document.createElement('i');
				const opensFolder = entry.isFolder || entry.type === 0;
				if (entry.action) {
					icon.className = entry.action === 'add-folder' ? 'fa-solid fa-folder-plus' : 'fa-solid fa-file-circle-plus';
				} else {
					icon.className = opensFolder ? 'fa-solid fa-folder-closed' : 'fa-solid fa-file';
				}
				icon.setAttribute('aria-hidden', 'true');

				if (opensFolder || entry.action) {
					const button = document.createElement('button');
					button.type = 'button';
					button.className = entry.action ? 'media-folder-open media-add' : 'media-folder-open';
					button.setAttribute('aria-label', entry.name);
					button.append(icon);
					cell.replaceChildren(button);
				} else {
					const button = document.createElement('button');
					button.type = 'button';
					button.className = 'media-file-open btn p-0 border-0';
					button.setAttribute('aria-label', entry.name);
					button.append(icon);
					if (preview) {
						const image = document.createElement('img');
						image.alt = '';
						image.loading = 'lazy';
						image.addEventListener('error', () => image.replaceWith(icon), { once: true });
						image.src = preview;
						button.replaceChildren(image);
					}
					cell.replaceChildren(button);
				}
			}
		},
		{
			data: 'name',
			className: 'name text-center',
			render: $.fn.dataTable.render.text(),
			createdCell: function (cell, name, entry) {
				cell.classList.toggle('media-action-label', Boolean(entry.action || entry.type === 0));
                const button = document.createElement('button');
                button.type = 'button';
                if (entry.action) {
                    button.className = 'media-add btn btn-dark text-truncate font-normalize w-100';
                    button.title = name;
                } else if (entry.isFolder || entry.type === 0) {
                    button.className = 'media-folder-open btn btn-dark text-truncate font-normalize ';
                } else {
                    button.className = 'media-file-open btn text-truncate font-normalize w-100 d-block';
                    button.title = name;
                }
                button.textContent = name;
                cell.replaceChildren(button);
			}
		},
		{
			data: 'size',
			className: 'size',
			defaultContent: '',
			render: function (size, type, entry) {
				if (type !== 'display' || size === null) {
					return size;
				}
				if (entry.isFolder) {
					return size + (size === 1 ? ' Datei' : ' Dateien');
				}
				return entry.sizeFormatted ?? (size + ' B');
			},
			createdCell: addMediaMetadataButton
		},
		{
			data: 'modified',
			className: 'modified',
			defaultContent: '',
			render: (timestamp, type) => type === 'display' && timestamp !== null
				? new Date(timestamp * 1000).toLocaleString('de-DE')
				: timestamp,
			createdCell: addMediaMetadataButton
		}
	],
	orderFixed: { pre: [0, 'asc'] },
	order: [[2, 'asc']]
});

const mediaSortButtons = $('#mediatable-sort button');
function updateMediaSortButtons() {
	const [[column, direction]] = mediaDataTable.order();
	mediaTable.attr('data-sort-column', column);
	mediaSortButtons.each(function () {
		const active = Number(this.dataset.sortColumn) === column;
		$(this).toggleClass('active', active).attr('aria-pressed', String(active));
		this.querySelector('span').textContent = active ? (direction === 'asc' ? ' \u2191' : ' \u2193') : '';
	});
}

mediaSortButtons.on('click', function () {
	const column = Number(this.dataset.sortColumn);
	const [[currentColumn, currentDirection]] = mediaDataTable.order();
	const direction = column === currentColumn && currentDirection === 'asc' ? 'desc' : 'asc';
	mediaDataTable.order([column, direction]).draw();
	updateMediaSortButtons();
});
updateMediaSortButtons();

mediaTable.on('click', '.media-file-open', function () {
	const entry = mediaDataTable.row($(this).closest('tr')).data();
	const modal = $('#mediatable-details');
	const body = modal.find('.modal-body').text('Dateidetails werden geladen \u2026');
	modal.find('.modal-title').text(entry.name);
	function showDetailsError() {
		body.text('Die Dateidetails konnten nicht geladen werden.');
	}
	const request = $.get('mediadetails.php', {
		view: 'modal',
		showfile: currentMediaFolder + '/' + entry.name
	}, null, 'html').done(function (html) {
		const content = $($.parseHTML(html)).filter('[data-media-details]');
		if (content.length === 1) {
			body.empty().append(content);
		} else {
			showDetailsError();
		}
	}).fail(function (_request, status) {
		if (status !== 'abort') {
			showDetailsError();
		}
	});
	modal.one('hidden.bs.modal', () => {
		request.abort();
		body.empty();
		this.focus();
	});
	modal.modal('show');
});

mediaTable.on('click', '.media-folder-open:not(.media-add)', function () {
	const entry = mediaDataTable.row($(this).closest('tr')).data();
	requestedMediaFolder = entry.target ?? currentMediaFolder.replace(/\/+$/, '') + '/' + entry.name;
	mediaDataTable.ajax.reload();
});

mediaTable.on('click', '.media-add', function () {
	const entry = mediaDataTable.row($(this).closest('tr')).data();
	const folder = currentMediaFolder;
	if (entry.action === 'add-file') {
		const target = folder + '/';
		if (mediaUploadTarget.value !== target) {
			mediaUploadTarget.value = target;
			createUploader('mediatable', function (_id, _name, result) {
				if (result.success && requestedMediaFolder.replace(/\/+$/, '') === folder) {
					mediaDataTable.ajax.reload(null, false);
				}
			});
		}
		mediaUpload.one('hidden.bs.modal', () => {
			if (document.contains(this)) {
				this.focus();
			}
		});
		mediaUpload.modal('show');
		return;
	}

	mediaFolderTarget = folder;
	mediaFolderName.val('');
	mediaFolderError.prop('hidden', true);
	mediaFolderModal.one('hidden.bs.modal', () => {
		if (document.contains(this)) {
			this.focus();
		}
	});
	mediaFolderModal.modal('show');
});

mediaFolderModal.find('form').on('submit', function (event) {
	event.preventDefault();
	if (mediaFolderSubmit.prop('disabled')) {
		return;
	}
	const name = mediaFolderName.val().trim();
	if (!name || /[\\/]/.test(name) || name === '.' || name === '..') {
		mediaFolderError.text('Bitte gib einen Ordnernamen ohne Pfad an.').prop('hidden', false);
		return;
	}
	const folder = mediaFolderTarget;
	mediaFolderError.prop('hidden', true);
	mediaFolderSubmit.prop('disabled', true);
	function showCreateError() {
		mediaFolderError.text('Der Ordner konnte nicht hinzugef�gt werden.').prop('hidden', false);
	}
	$.post('api/ajax.createnewdir.php', {
		subdirto: folder + '/',
		newdirname: name,
		mediatype: folder.split('/')[2]
	}).always(function () {
		mediaFolderSubmit.prop('disabled', false);
	}).done(function (result) {
		if (String(result).trim() !== '1') {
			showCreateError();
			return;
		}
		mediaFolderModal.modal('hide');
		if (requestedMediaFolder.replace(/\/+$/, '') === folder) {
			mediaDataTable.ajax.reload(null, false);
		}
	}).fail(showCreateError);
});
</script>
</div>
<?php

include ($extern) ? ("data/include/footerempty.inc.php") : ("data/include/footer.inc.php");
