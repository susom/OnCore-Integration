<?php

namespace Stanford\OnCoreIntegration;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;

/** @var \Stanford\OnCoreIntegration\OnCoreIntegration $module */

header('Content-Type: application/json');

$isAuthorized = false;
if (PHP_SAPI === 'cli') {
    $isAuthorized = true;
} else {
    $savedSecret = $module->getSystemSetting('cron-shared-secret');
    $sentSecret = $_SERVER['HTTP_X_ONCORE_CRON_SECRET'] ?? '';
    if (is_string($savedSecret) && $savedSecret !== '' && is_string($sentSecret) && $sentSecret !== '' && hash_equals($savedSecret, $sentSecret)) {
        $isAuthorized = true;
    } elseif (!defined('NOAUTH') && $module->isSuperUser() && (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')) {
        // In REDCap 17.6+, System::checkCsrfToken() unsets $_POST['redcap_csrf_token'] and pushes a new token
        // onto $_SESSION['redcap_csrf_token'] before module pages run, so validate against module-owned
        // $_SESSION['oncore_csrf_token'] or any token in $_SESSION['redcap_csrf_token'].
        $providedCsrf = $_POST['oncore_csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $sessionToken = $_SESSION['oncore_csrf_token'] ?? '';
        $redcapTokens = $_SESSION['redcap_csrf_token'] ?? null;
        if (is_string($providedCsrf) && $providedCsrf !== '') {
            if (is_string($sessionToken) && $sessionToken !== '' && hash_equals($sessionToken, $providedCsrf)) {
                $isAuthorized = true;
            } elseif (is_array($redcapTokens)) {
                foreach ($redcapTokens as $rcToken) {
                    if (is_string($rcToken) && $rcToken !== '' && hash_equals($rcToken, $providedCsrf)) {
                        $isAuthorized = true;
                        break;
                    }
                }
            }
        }
    }
}

if (!$isAuthorized) {
    http_response_code(403);
    echo json_encode(array('status' => 'error', 'message' => 'Access Denied'));
    exit;
}

try {
    global $Proj;
    $rawAction = $_POST['action'] ?? ($_GET['action'] ?? '');
    $action = is_string($rawAction) ? $rawAction : '';
    if (!$module->users) {
        $module->setUsers(new Users($module->getProjectId(), $module->PREFIX, null, $module->getCSRFToken()));
    }
    if ($action == 'protocols') {
        $protocols = $module->getProtocols()->searchOnCoreProtocolsViaIRB($Proj->project['project_irb_number']);
        if (count($protocols) == 1) {
            $module->getProtocols()->processCron($module->getProjectId(), $Proj->project['project_irb_number'], $protocols[0]['protocolId'], $module->getDefinedLibraries());
            $result = json_encode(array('status' => 'success', 'message' => 'Protocols Cron completed for pid ' . (int)$module->getProjectId()), JSON_THROW_ON_ERROR);
        } else {
            $result = json_encode(array('status' => 'success', 'message' => $Proj->project['project_irb_number'] . ' has multiple OnCore Protocols. No Action is done.'), JSON_THROW_ON_ERROR);
        }

    } elseif ($action == 'subjects') {
        $module->getProtocols()->syncRecords();
        $result = json_encode(array('status' => 'success', 'message' => 'Subjects Cron completed for pid ' . (int)$module->getProjectId()), JSON_THROW_ON_ERROR);
    } elseif ($action == 'auto_pull') {
        if ($module->getProtocols()->getEntityRecord()['status'] == OnCoreIntegration::ONCORE_PROTOCOL_STATUS_YES) {
            $module->getProtocols()->autoPullFromOnCore();
            $result = json_encode(array('status' => 'success', 'message' => 'OnCore Subjects auto pulled into pid ' . (int)$module->getProjectId()), JSON_THROW_ON_ERROR);
        } else {
            $result = json_encode(array('status' => 'success', 'message' => 'OnCore Subjects were not synced because the protocol is not approved'), JSON_THROW_ON_ERROR);
        }
    } elseif ($action == 'redcap_only') {
        $module->getProtocols()->syncREDCapRecords();
        $result = json_encode(array('status' => 'success', 'message' => 'REDCap Records Cron completed for pid ' . (int)$module->getProjectId()), JSON_THROW_ON_ERROR);
    } elseif ($action == 'clean_up') {
        $entity = $module->getProtocols()->getEntityRecord();
        $module->deleteLinkageRecords($entity['redcap_project_id'], $entity['oncore_protocol_id']);
        $module->deleteProtocolRecord($entity['redcap_project_id'], $entity['oncore_protocol_id']);
        $result = json_encode(array('status' => 'success', 'message' => 'Cleanup cron completed for pid ' . (int)$module->getProjectId()), JSON_THROW_ON_ERROR);
    } else {
        http_response_code(400);
        echo json_encode(array('status' => 'error', 'message' => 'Unknown action'));
        exit;
    }
    echo $result;
} catch (\LogicException|ClientException|GuzzleException $e) {
    Entities::createException($e->getMessage());
    http_response_code(500);
    echo json_encode(array('status' => 'error', 'data' => [], 'message' => 'An error occurred while running the cron action.'));
} catch (\Exception $e) {
    Entities::createException($e->getMessage());
    http_response_code(500);
    echo json_encode(array('status' => 'error', 'message' => 'An error occurred while running the cron action.'));
}
?>
