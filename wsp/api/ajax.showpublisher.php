<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version GIT
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();

	$wspdir = str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".($_SESSION['wspvars']['wspbasediradd'] ?? "")."/".($_SESSION['wspvars']['wspbasedir'] ?? "")));

	require $wspdir.'/data/include/globalvars.inc.php';
    require $wspdir.'/data/include/usestat.inc.php';
	require $wspdir.'/data/include/wsplang.inc.php';
	require_once $wspdir."/data/include/dbaccess.inc.php";
	require_once $wspdir."/data/include/funcs.inc.php";
	require $wspdir."/data/include/errorhandler.inc.php";
	require $wspdir."/data/include/siteinfo.inc.php";

if (($_POST['format'] ?? '') === 'datatable') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');

    $rights = $_SESSION['wspvars']['rights'] ?? [];
    $publisherMode = (int) ($rights['publisher'] ?? 0);
    $isAdmin = (int) ($_SESSION['wspvars']['usertype'] ?? 0) === 1;
    if (!$isAdmin && $publisherMode === 0) {
        wspForbid();
    }

    $languages = $_SESSION['wspvars']['tmplang']['languages']['shortcut'] ?? [];
    $language = $_POST['language'] ?? $_SESSION['wspvars']['workspacelang'] ?? 'de';
    if (!is_string($language) || ($languages !== [] && !in_array($language, $languages, true))) {
        http_response_code(400);
        echo '{"error":"invalid_publisher_language"}';
        exit;
    }
    $parseDirectories = (int) ($_SESSION['wspvars']['publisherdata']['parsedirectories'] ?? 0) === 1;
    $allowedPages = array_map('intval', (array) ($rights['publisher_array'] ?? []));
    $result = doSQL(
        "SELECT m.mid, m.connected, m.description, m.langdescription, m.isindex, m.level,
                m.editable, m.offlink, m.forwardmenu, m.contentchanged,
                q.lastDone, q.pending
         FROM menu m
         LEFT JOIN (
            SELECT param, MAX(done) AS lastDone, MAX(done = 0) AS pending
            FROM wspqueue
            WHERE action IN ('publishitem', 'publishstructure', 'publishcontent', 'renamestructure')
            GROUP BY param
         ) q ON q.param = CAST(m.mid AS CHAR)
         WHERE m.trash = 0
         ORDER BY m.position, m.mid"
    );
    if (!$result['res']) {
        http_response_code(500);
        echo '{"error":"publisher_load_failed"}';
        exit;
    }

    $children = [];
    foreach ($result['set'] as $page) {
        $children[(int) $page['connected']][] = $page;
    }

    $rows = [];
    $appendPages = static function (int $parent) use (
        &$appendPages, &$rows, $children, $isAdmin, $publisherMode, $allowedPages, $language, $parseDirectories
    ): void {
        foreach ($children[$parent] ?? [] as $page) {
            $id = (int) $page['mid'];
            $editable = !in_array((int) $page['editable'], [0, 2], true);
            $publishesFile = $editable && trim($page['offlink'] ?? '') === '' && (int) $page['forwardmenu'] !== 1;
            if (!$publishesFile && empty($children[$id])) {
                continue;
            }

            $visible = $isAdmin || $publisherMode === 1
                || ($publisherMode > 100 && wspCanAccessPages('contents', [$id]))
                || ($publisherMode > 1 && $publisherMode < 100 && in_array($id, $allowedPages, true));
            if ($visible) {
                $name = trim(stripslashes($page['description'] ?? ''));
                $translations = unserializeBroken($page['langdescription'] ?? '');
                if (is_array($translations) && trim($translations[$language] ?? '') !== '') {
                    $name = trim(stripslashes($translations[$language]));
                }
                $isIndex = (int) $page['isindex'] === 1;
                if ($parseDirectories) {
                    $path = $isIndex && $parent === 0
                        ? returnPath($id, -1, '', $language)
                        : returnPath($id, 1, '', $language);
                } else {
                    $path = $isIndex && (int) $page['level'] === 1
                        ? rtrim(returnPath($id, 0, '', $language), '/') . '/index.php'
                        : returnPath($id, 2, '', $language);
                }

                $change = (int) $page['contentchanged'];
                $rows[] = [
                    'id' => $id,
                    'name' => $name !== '' ? $name : returnIntLang('structure no name defined', false),
                    'path' => preg_replace('~/+~', '/', $path),
                    'structureChanged' => in_array($change, [1, 3, 4, 5, 7], true),
                    'contentChanged' => in_array($change, [2, 3, 5], true),
                    'lastPublished' => (int) ($page['lastDone'] ?? 0),
                    'selectable' => $publishesFile && ($isAdmin || $publisherMode < 100) && !(int) ($page['pending'] ?? 0),
                    'queued' => (bool) ($page['pending'] ?? false),
                    'preview' => $publishesFile ? 'showpreview.php?' . http_build_query([
                        'previewid' => $id,
                        'previewlang' => $language,
                    ]) : null,
                ];
            }
            $appendPages($id);
        }
    };
    $appendPages(0);
    echo json_encode(['data' => $rows], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}


	if (!(isset($_REQUEST['showpublish'])) || trim($_REQUEST['showpublish'])==''): $_REQUEST['showpublish'] = 'all'; endif;
	if (!(isset($_REQUEST['searchpublish']))): $_REQUEST['searchpublish'] = ''; endif;
	
	$starttime = microtime(true);
	
	echo "<table class='publishinglist tablelist' id='contentpublisher'>";
	$linecount = 0;
	if ($_SESSION['wspvars']['rights']['publisher']>1):
		$showmidpath = $_SESSION['wspvars']['rights']['publisher_array'];
	else:
		$showmidpath = array();
	endif;
	$publish = getPublisherStructure(0, array(), $showmidpath, $_SESSION['wspvars']['workspacelang'], trim($_REQUEST['showpublish']), trim($_REQUEST['searchpublish']));
	$scriptsize = strlen(serialize($publish));
	$sc = array('b','kb','mb','gb');
	$scpos = 0;
	while($scriptsize>1024):
		$scriptsize = ceil($scriptsize/1024);
		$scpos++;
	endwhile;
	$memsize = memory_get_usage();
	$mc = array('b','kb','mb','gb');
	$mcpos = 0;
	while($memsize>1024):
		$memsize = ceil($memsize/1024);
		$mcpos++;
	endwhile;
	if ($publish!=''):
		echo $publish;
	else:
		echo '<tr><td class="tablecell eight" style="text-align: center;">'.returnIntLang('publisher no data matching', false).'</td></tr>';
	endif;
	echo "</table>";

// EOF ?>
