<?php
use Dusk\Backup\Schedules;
use Dusk\Backup\Vault;
require dirname(__DIR__).'/offline-files.php';
require dirname(__DIR__).'/src/class-vault.php';
require dirname(__DIR__).'/src/class-schedules.php';
$zone = new DateTimeZone('Europe/Berlin');
foreach([
    ['daily','2026-03-28 09:00','2026-03-29 08:15 +02:00'],
    ['daily','2026-10-24 09:00','2026-10-25 08:15 +01:00'],
    ['weekly','2026-03-27 04:00','2026-03-30 08:15 +02:00'],
    ['monthly','2026-12-30 17:00','2027-01-01 08:15 +01:00'],
    ['monthly','2028-02-29 11:10','2028-03-01 08:15 +01:00']
] as [$interval,$start,$expected]){
    $now = new DateTimeImmutable($start,$zone);
    $next = Schedules::next(['interval'=>$interval,'at'=>'08:15','weekday'=>1],$now);
    Vault::check($now->setTimestamp($next)->format('Y-m-d H:i P')===$expected,'calendar');
}
Vault::check(false===Schedules::earliest([]),'empty');
echo "Spring and autumn DST, weekday, leap day and year boundary passed.\n";
