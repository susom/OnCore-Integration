<?php

namespace Stanford\OnCoreIntegration;

class Entities
{
    use emLoggerTrait;

    const GENERAL = 0;
    const PUSH_TO_ONCORE_FROM_ONCORE = 1;
    const PUSH_TO_ONCORE_FROM_ON_STAGE = 2;
    const PUSH_TO_ONCORE_FROM_REDCAP = 3;
    const PULL_FROM_ONCORE = 4;

    /**
     * @var \REDCapEntity\EntityFactory
     */
    private $factory;

    public $errors = '';

    /** @var OnCoreIntegration */
    private static $module;

    /**
     * The module, for its query(). Most helpers here are static and called from places that don't hold it.
     * @return OnCoreIntegration
     */
    public static function module()
    {
        return self::$module ?? self::$module = new OnCoreIntegration();
    }

    /** Project that a system cron is working on; such a cron has no PROJECT_ID. */
    private static $cronProjectId = null;

    public static function setCronProject($projectId): void
    {
        self::$cronProjectId = $projectId === null ? null : (int)$projectId;
    }

    /**
     * Create log record in Entity OnCore Actions log table
     * @param $message
     * @param $url
     * @param $response
     * @param $type
     * @return void
     */
    public static function createLog($message, $skip = false, $projectId = null)
    {
        $data = array(
            'message' => $message,
            'url' => '',
            'response' => '',
            'type' => 0
        );

        if (!$skip) {
            // use this to reduce Mysql Server Gone error.
            $table = OnCoreIntegration::REDCAP_ENTITY_ONCORE_REDCAP_API_ACTIONS_LOG;
            $now = time();
            $effectivePid = $projectId !== null ? (int)$projectId : (defined('PROJECT_ID') ? (int)PROJECT_ID : self::$cronProjectId);
            if ($effectivePid !== null && $effectivePid > 0) {
                $sql = "INSERT INTO `{$table}` (`message`, `url`, `response`, `type`, `created`, `updated`, `redcap_project_id`) VALUES (?, ?, ?, ?, ?, ?, ?)";
                $params = [$message, $data['url'], $data['response'], $data['type'], $now, $now, $effectivePid];
            } else {
                $sql = "INSERT INTO `{$table}` (`message`, `url`, `response`, `type`, `created`, `updated`) VALUES (?, ?, ?, ?, ?, ?)";
                $params = [$message, $data['url'], $data['response'], $data['type'], $now, $now];
            }

            try {
                self::module()->query($sql, $params);
            } catch (\Exception $exception) {
                $e = (new Entities);
                $e->emError('Could not create log');
            }
        }

    }

    public static function wasLogReportedToday($message)
    {
        // check if message was reported in last 24 hours.
        $table = OnCoreIntegration::REDCAP_ENTITY_ONCORE_REDCAP_API_ACTIONS_LOG;
        $sql = "SELECT * FROM `{$table}` WHERE message = ? AND created > (UNIX_TIMESTAMP() - 86400)";
        $q = self::module()->query($sql, [(string)$message]);
        return $q->num_rows > 0;
    }

    public static function createDebugLog($message, $triggerException = false, $onceDaily = false)
    {
        $e = (new OnCoreIntegration());
        if ($e->emLoggerInstance() && $e->emLoggerDebugMode()) {
            self::createLog($message);
            if ($triggerException) {
                throw new \Exception($message);
            }
        }
    }

    public static function getTypeText($type)
    {
        switch ($type) {
            case self::GENERAL:
                return 'General';
            case self::PUSH_TO_ONCORE_FROM_ONCORE:
                return 'Push to OnCore from Existing OnCore Subject';
            case self::PUSH_TO_ONCORE_FROM_ON_STAGE:
                return 'Push to OnCore from Existing OnStage Subject';
            case self::PUSH_TO_ONCORE_FROM_REDCAP:
                return 'Push to OnCore from REDCap Record';
            case self::PULL_FROM_ONCORE:
                return 'Pull From OnCore';
        }
    }

    /**
     * Create an Exception message in Entity OnCore Actions log table
     * @param $message
     * @return void
     */
    public static function createException($message, $projectId = null)
    {
        //(new Entities)->emError('Could not create log');
        // Test
        self::createLog('EXCEPTION: ' . $message, false, $projectId);
    }

    private function resolveTable($table)
    {
        switch ($table) {
            case OnCoreIntegration::ONCORE_PROTOCOLS:
                return OnCoreIntegration::REDCAP_ENTITY_ONCORE_PROTOCOLS;
            case OnCoreIntegration::ONCORE_SUBJECTS:
                return OnCoreIntegration::REDCAP_ENTITY_ONCORE_SUBJECTS;
            case OnCoreIntegration::ONCORE_REDCAP_RECORD_LINKAGE:
                return OnCoreIntegration::REDCAP_ENTITY_ONCORE_REDCAP_RECORD_LINKAGE;
            case OnCoreIntegration::ONCORE_ADMINS:
                return OnCoreIntegration::REDCAP_ENTITY_ONCORE_ADMINS;
            default:
                throw new \Exception($table . ' is not recognized!');
        }
    }

    private function validateIdentifier($identifier)
    {
        if (!is_string($identifier) || !preg_match('/^[a-zA-Z0-9_]+$/', $identifier)) {
            throw new \InvalidArgumentException('Invalid SQL identifier.');
        }
        return $identifier;
    }

    public function create($table, $data)
    {
        $tableName = $this->validateIdentifier($this->resolveTable($table));
        $data['created'] = time();
        $data['updated'] = time();

        $columns = [];
        $params = [];
        foreach ($data as $key => $item) {
            $columns[] = '`' . $this->validateIdentifier($key) . '`';
            if (is_array($item)) {
                $params[] = json_encode($item, JSON_THROW_ON_ERROR);
            } else {
                $params[] = $item;
            }
        }
        $placeholders = implode(',', array_fill(0, count($columns), '?'));
        $sql = "INSERT INTO `{$tableName}` (" . implode(',', $columns) . ") VALUES ({$placeholders})";
        try {
            self::module()->query($sql, $params);
        } catch (\Exception $exception) {
            $this->errors = db_error() ?: $exception->getMessage();
            $e = (new Entities);
            $e->emError('Could not create entity record');
            return null;
        }
        $id = (int)db_insert_id();
        return self::module()->query("SELECT * FROM `{$tableName}` WHERE id = ?", [$id])->fetch_assoc();
    }

    public function update($table, $id, $data, $redcapProjectId = null)
    {
        $tableName = $this->validateIdentifier($this->resolveTable($table));
        $id = (int)$id;
        if ($id <= 0) {
            return false;
        }
        $data['updated'] = time();

        $assignments = [];
        $params = [];
        foreach ($data as $key => $item) {
            $assignments[] = '`' . $this->validateIdentifier($key) . '` = ?';
            if (is_array($item)) {
                $params[] = json_encode($item, JSON_THROW_ON_ERROR);
            } else {
                $params[] = $item;
            }
        }
        $sql = "UPDATE `{$tableName}` SET " . implode(',', $assignments) . " WHERE id = ?";
        $params[] = $id;
        if ($redcapProjectId !== null) {
            $sql .= " AND redcap_project_id = ?";
            $params[] = (int)$redcapProjectId;
        }
        return self::module()->query($sql, $params);
    }

    public static function getREDCapProjectLogs($pid)
    {
        $result = [];
        $table = OnCoreIntegration::REDCAP_ENTITY_ONCORE_REDCAP_API_ACTIONS_LOG;
        $records = self::module()->query("SELECT * FROM `{$table}` WHERE redcap_project_id = ?", [(int)$pid]);
        while ($row = $records->fetch_assoc()) {
            unset($row['redcap_project_id']);
            $row['created'] = date('m-d-Y h:i:s', $row['created']);
            $row['updated'] = date('m-d-Y h:i:s', $row['updated']);
            $result[] = $row;
        }
        return $result;
    }

}
