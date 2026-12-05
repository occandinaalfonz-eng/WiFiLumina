<?php
// Helper (never called directly): business-rule functions.
require_once __DIR__ . '/_db.php';

function body(): array {
  return json_in();
}

// Prorated charge for a plan change in the middle of the month:
// (old fee / days in month) * days on old plan + (new fee / days in month) * days on new plan
function prorate(float $oldFee, float $newFee, string $changeDate): float {
  $d           = new DateTime($changeDate);
  $daysInMonth = (int)$d->format('t');
  $daysOld     = (int)$d->format('j') - 1;     // days on the old plan
  $daysNew     = $daysInMonth - $daysOld;      // days on the new plan
  return round(($oldFee / $daysInMonth) * $daysOld
             + ($newFee / $daysInMonth) * $daysNew, 2);
}

function valid_month(string $m): bool {          // expects YYYY-MM
  return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m);
}
