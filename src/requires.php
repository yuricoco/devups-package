<?php

/**
 * Created by PhpStorm.
 * User: Aurelien Atemkeng
 * Date: 8/15/2018
 * Time: 4:21 PM
 */

require 'devups/ModuleConfig/devups.moduleconfig.php';
require 'devups/ModuleAdmin/devups.moduleadmin.php';
require 'devups/ModuleLang/devups.modulelang.php';
require 'devups/ModuleLog/devups.modulelog.php';
//require 'devups/ModuleWebservice/devups.modulewebservice.php';

require 'devupscms/ModuleNotification/devupscms.modulenotification.php';
require 'devupscms/ModulePushNotification/devupscms.modulepushnotification.php';
require 'devupscms/ModuleTree/devupscms.moduletree.php';
require 'devupscms/ModuleCms/devupscms.modulecms.php';
require 'devupscms/ModuleData/devupscms.moduledata.php';
require 'devupscms/ModuleReporting/devupscms.modulereporting.php';
require 'devupscms/ModuleLocation/devupscms.modulelocation.php';

require 'devupsfront/ModuleUser/devupsfront.moduleuser.php';

if (file_exists(__DIR__ . '/devupstest/ModuleTest/devupstest.moduletest.php'))
    require 'devupstest/ModuleTest/devupstest.moduletest.php';