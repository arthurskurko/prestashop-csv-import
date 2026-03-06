<?php
require '/var/www/html/config/config.inc.php';
// Reset password for employee ID 1 to 'admin123'
$id = 1;
$new = 'admin123';
$e = new Employee($id);
if (!Validate::isLoadedObject($e)) {
    echo "EMPLOYEE_NOT_FOUND\n";
    exit(1);
}
$e->passwd = Tools::encrypt($new);
$ok = $e->update();
echo ($ok ? "UPDATED\n" : "FAILED\n");
