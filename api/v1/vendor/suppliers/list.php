<?php
// Senarai pembekal vendor sesi (dikongsi semua koperasi).
require __DIR__ . '/../../../../core/bootstrap.php';

Request::requireMethod('GET');
VendorAuth::requireRole(VendorAuth::PANEL_ROLES);
ModuleAccess::requireVendor(VendorAuth::vendorId(), 'suppliers'); // pembekal dikongsi semua koperasi vendor (W8)

$job = new ListSuppliersJob(VendorAuth::vendorId(), Request::all());
Response::ok($job->run());
