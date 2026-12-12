<?php

use OCP\Util;

$appId = OCA\Decidiq\AppInfo\Application::APP_ID;
// The library stylesheet (LibraryStylesheetCopy writes css/nextcloud-vue.css), linked as on
// the app pages: the settings bundle no longer carries the library sheet as text.
Util::addStyle($appId, 'nextcloud-vue');
Util::addScript($appId, $appId . '-settings');
?>
<div id="decidiq-settings"></div>
