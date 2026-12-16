<?php
/*
 * Module Bizuno main methods
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * DISCLAIMER
 * Do not edit or add to this file if you wish to upgrade Bizuno to newer
 * versions in the future. If you wish to customize Bizuno for your
 * needs please contact PhreeSoft for more information.
 *
 * @name       Bizuno ERP
 * @author     Dave Premo, PhreeSoft <support@phreesoft.com>
 * @copyright  2008-2026, PhreeSoft, Inc.
 * @license    https://www.gnu.org/licenses/agpl-3.0.txt
 * @version    7.x Last Update: 2026-04-26
 * @filesource /controllers/bizuno/main.php
 */

namespace bizuno;

class bizunoMain
{
    public $moduleID = 'bizuno';
    public $lang;

    function __construct()
    {
    }

    /**
     * generates the structure for the home page and any main menu dashboard page
     * @param array $layout - structure coming in
     */
    public function bizunoHome(&$layout)
    {
        $mIDdef= getUserCache('profile', 'userID') ? 'home' : 'portal';
        $title = getModuleCache('bizuno', 'settings', 'company', 'primary_name');
        if (empty($title)) { $title = portalGetBizIDVal(getUserCache('business', 'bizID'), 'title'); }
        $menuID= clean('menuID', ['format'=>'text','default'=>$mIDdef], 'get');
        $modTitle= !empty($menuID) ? lang($menuID) : lang('title');
        $data  = ['title'=>"$title - ".$modTitle,
            'jsHead'=>['menu_id'=>"var menuID='$menuID';"]];
        viewDashJS($data);
        $layout = array_replace_recursive(viewMain(), $data);
    }

    /**
     *
     * @global type $io
     * @param type $layout
     * @return type
     */
    public function attachRows(&$layout=[])
    {
        global $io;
        if (!validateAccess('profile', 1)) { return; }
        $mID   = clean('mID',   'cmd',     'get');
        $prefix= clean('prefix','filename','get');
        if (empty($mID)) { msgAdd('Bad ID'); return; }
        $path  = getModuleCache($mID,'properties','attachPath')."$prefix";
        $rows  = $io->fileReadGlob($path, $io->getValidExt('file'));
        $layout = array_replace_recursive($layout, ['type'=>'raw', 'content'=>json_encode(['total'=>sizeof($rows), 'rows'=>$rows])]);
    }

    public function dashboard(&$layout=[])
    {
        $data  = [];
        viewDashJS($data);
        $menuID= clean('menuID', ['format'=>'text','default'=>'home'], 'get');
        $data['jsHead']['menu_id'] = "var menuID='$menuID';";
        $cols  = getColumns();
        $width = round(100/$cols, 0);
        $html  = '';
        for ($i=0; $i<$cols; $i++) { $html .= "\n".'<div style="width:'.$width.'%"></div>'; }
        $data['divs']['bodyDash'] = ['order'=>50,'styles'=>['clear'=>'both'],'attr'=>['id'=>'dashboard'],'type'=>'html','html'=>$html];
        $layout = array_replace_recursive(viewMain(), $data);
    }

    /**
     * Serves a link's icon for the Company Links and My Links dashboards. The URL comes signed from viewFavicon(), so
     * this route only fetches icons for links Bizuno itself rendered. Icons come from the site itself, cached for 14-28 days.
     */
    public function favicon(&$layout=[])
    {
        $enc = clean('u', 'cmd', 'get');
        $sig = clean('s', 'cmd', 'get');
        $url = (string)base64_decode(strtr($enc, '-_', '+/'));
        if ($url==='' || empty($sig) || !hash_equals(bizSessionMAC(['favicon', $url]), $sig)) {
            if (!headers_sent()) { http_response_code(404); }
            exit();
        }
        if (function_exists('session_write_close')) { session_write_close(); } // let the other icon requests run in parallel
        $data = faviconGet($url);
        if (!headers_sent()) {
            header('Content-Type: '.faviconMime($data));
            header('Content-Length: '.strlen($data));
            header('Cache-Control: private, max-age=86400');
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox"); // SVG icons cannot run script
        }
        echo $data;
        exit();
    }

    /**
     * Used to refresh session timer to keep log in alive. Forces sign off after 8 hours if no user actions are detected.
     */
    public function sessionRefresh(&$layout) {
    } // nothing to do, just reset session clock

    /**
     * generates the pop up encryption form
     * @param array $layout - structure coming in
     * @return modified $layout
     */
    public function encryptionForm(&$layout) {
        if (!validateAccess('profile', 1)) { return; }
        $icnSave= ['icon'=>'save','events'=>['onClick'=>"jsonAction('bizuno/main/encryptionSet', 0, jqBiz('#pwEncrypt').val());"]];
        $inpEncr= ['options'=>['value'=>"''"],'attr'=>['type'=>'password','value'=>'']];
        $html   = lang('msg_enter_encrypt_key').'<br />'.html5('pwEncrypt', $inpEncr).html5('', $icnSave);
        $js     = "jqBiz('#winEncrypt').keypress(function(event) {
    var keycode = (event.keyCode ? event.keyCode : event.which);
    if (keycode==13) jsonAction('bizuno/main/encryptionSet', 0, jqBiz('#pwEncrypt').val());
});
bizFocus('pwEncrypt');";
        $data = ['type'=>'divHTML',
            'divs'   => ['divEncrypt'=>['order'=>50,'type'=>'html','html'=>$html]],
            'jsReady'=> ['init'=>$js]];
        $layout = array_replace_recursive($layout, $data);
    }

    /**
     * Validates and sets the encryption key, if successful
     * @param array $layout - structure coming in
     * @return modified structure
     */
    public function encryptionSet(&$layout)
    {
        if (!validateAccess('profile', 1)) { return; }
        $error  = false;
        $key    = clean('data', 'password', 'get');
        $encKey = getModuleCache('bizuno', 'encKey', false, false, '');
        if (!$encKey) { return msgAdd(lang('err_encryption_not_set', $this->moduleID)); }
        if ($key && $encKey) {
            $stack = explode(':', $encKey);
            if (sizeof($stack) != 2) {
                $error = true;
            } elseif (!hash_equals((string)$stack[0], md5($stack[1] . $key))) {
                // Constant-time comparison — replaces the original `<>` byte-by-byte compare.
                // MD5 retained for compatibility with any encKey rows persisted by 6.x installs;
                // upgrading the digest needs to be paired with restoring the writer that 7.x dropped.
                $error = true;
            }
        } else { $error = true; }
        if ($error) { return msgAdd(lang('err_login_failed')); }
        setUserCache('profile', 'admin_encrypt', $key);
        $layout = array_replace_recursive($layout, ['content'=>['action'=>'eval','actionData'=>"bizWindowClose('winEncrypt'); jqBiz('#ql_encrypt').hide();"]]);
    }

    /*
     * Downloads a file to the user
     */
    public function fileDownload()
    {
        global $io;
        if (!validateAccess('phreeform', 1, true)) { return; } // changed to 'phreeform' security to enable download across Bizuno modules
        $path = clean('pathID', 'path', 'get');
        $file = clean('fileID', 'file', 'get');
        $parts = explode(":", $file, 2);
        if (sizeof($parts) > 1) { // if file contains a prefix the format will be: prefix:prefixFilename
            $dir  = $path.$parts[0];
            $file = str_replace($parts[0], '', $parts[1]);
        } else {
            $dir  = $path;
            $file = $file;
        }
        $real    = realpath(BIZUNO_DATA.$dir.$file);
        $backups = realpath(BIZUNO_DATA.'backups');
        if ($real && $backups && strpos($real, rtrim($backups, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) === 0 && !validateAccess('admin', 4)) { return; } // database backups: full admin only
        msgLog(lang('download').' - '.$file);
        msgDebug("\n".lang('download').' - '.$file);
        $io->download('file', $dir, $file);
    }

    /**
     * Resolves a request-supplied path (relative to BIZUNO_DATA) to a single deletable file, or messages
     * and returns false. Rejects wildcards, '..', absolute paths, PHP/.htaccess files, anything under
     * myExt/, the per-install key and anything outside BIZUNO_DATA; backups/ requires admin level 4.
     * @param string $file
     * @return string|false - real path of the file
     */
    private function safeDataFile($file)
    {
        $rel = ltrim(str_replace('\\', '/', (string)$file), '/');
        if ($rel === '' || strpbrk($rel, "*?[]{}\0") !== false || preg_match('#(^|/)\.\.(/|$)#', $rel)) { msgAdd('Invalid path!'); return false; }
        $lower = strtolower($rel);
        if (preg_match('#\.(php\d?|phtml|phar)$|(^|/)\.htaccess$#', $lower) || strpos($lower, 'myext/') === 0 || $lower === 'biz-instance-key.php') {
            msgAdd('This file cannot be deleted here.'); return false;
        }
        $base = realpath(BIZUNO_DATA);
        $real = realpath(BIZUNO_DATA.$rel);
        if ($base === false || $real === false || !is_file($real) || strpos($real, rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) !== 0) { msgAdd('Invalid path!'); return false; }
        $myExt = realpath(BIZUNO_DATA.'myExt');
        if ($myExt && strpos($real, rtrim($myExt, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) === 0) { msgAdd('This file cannot be deleted here.'); return false; } // also via symlinks
        $backups = realpath(BIZUNO_DATA.'backups');
        if ($backups && strpos($real, rtrim($backups, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) === 0 && !validateAccess('admin', 4)) { return false; }
        return $real;
    }

    /**
     * Deletes a file from the myBiz folder
     * @param array $layout - structure coming in
     */
    public function fileDelete(&$layout=[])
    {
        global $io;
        $secID= clean('secID','cmd', 'get');
        $dgID = clean('rID',  'text','get');
        $file = clean('data', 'text','get');
        if (!validateAccess(!empty($secID)?$secID:'admin', 4)) { return; }
        // SECURITY: secID and the path both come from the request, so the path is confined here: one
        // existing regular file inside BIZUNO_DATA, no wildcards or '..', never code or the instance key,
        // and backups need full admin rights. (io::fileDelete() globs, so it is not used directly.)
        if (!$real = $this->safeDataFile($file)) { return; }
        msgDebug("\nDeleting dgID = $dgID and file = $file");
        @unlink($real);
        msgLog(lang('delete').' - '.$file);
        msgDebug("\n".lang('delete').' - '.$file);
        $layout = array_replace_recursive($layout, ['content'=>['action'=>'eval',
            'actionData'=>"var row=jqBiz('#$dgID').datagrid('getSelected');
var idx=jqBiz('#$dgID').datagrid('getRowIndex', row);
jqBiz('#$dgID').datagrid('deleteRow', idx);"]]);
    }
}
