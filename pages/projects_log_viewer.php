<?php


namespace Stanford\OnCoreIntegration;

/** @var \Stanford\OnCoreIntegration\OnCoreIntegration $module */

try {
    $right = $module->framework->getRights(USERID);
    if (!$right['design'] && !$module->isSuperUser()) {
        throw new \Exception($module::getActionExceptionText(''));
    }
    ?>

    <script src="https://code.jquery.com/jquery-3.5.1.js" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/1.13.1/js/jquery.dataTables.min.js" crossorigin="anonymous"></script>
    <style>
        #project-logs_wrapper{
            padding-right:20px;
        }
    </style>
    <table id="project-logs" class="display" style="width:100%">
        <thead>
        <tr>
            <th>id</th>
            <th>message</th>
            <th>type</th>
            <th>created</th>
            <th>updated</th>
        </tr>
        </thead>
        <tbody>
        <?php
        foreach (Entities::getREDCapProjectLogs($module->getProjectId()) as $record) {
            ?>
            <tr>
                <td><?php echo htmlspecialchars((string)$record['id'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?php echo htmlspecialchars((string)$record['message'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?php echo htmlspecialchars((string)Entities::getTypeText($record['type']), ENT_QUOTES, 'UTF-8') ?></td>
                <td><?php echo htmlspecialchars((string)$record['created'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?php echo htmlspecialchars((string)$record['updated'], ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <?php
        }
        ?>
        </tbody>
    </table>
    <script>
        $(document).ready(function () {
            $('#project-logs').DataTable({
                "pageLength": 100,
                order: [[0, "desc"]]
            });
        });
    </script>

    <?php
} catch (\Exception $e) {
    ?>
    <div class="alert-danger alert"><?php echo htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'); ?></div>
    <?php
}
