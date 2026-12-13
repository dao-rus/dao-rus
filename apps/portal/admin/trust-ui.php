<?php
declare(strict_types=1);
// Compatibility only; all verification is managed in the unified roster.
function trust_admin(): never {
    if(empty($_SESSION['admin'])){http_response_code(403);exit;}
    header('Location: /admin/?section=roster',true,303);exit;
}
