<?php

namespace Stanford\OnCoreIntegration;

/** @var \Stanford\OnCoreIntegration\OnCoreIntegration $this */
?>
<script>
    window.onload = function () {
        var msg = <?php echo json_encode((string)$this->message, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        var alertDiv = $('<div class="rounded alert alert-danger"></div>');
        var rowDiv = $('<div class="row"></div>');
        rowDiv.append('<div class="col-2"><i style="font-size: 30px; margin-left: 20%;" class="fas fa-times"></i></div>');
        var msgCol = $('<div class="col-8"></div>').text('OnCore Integration Error: ' + msg);
        rowDiv.append(msgCol);
        alertDiv.append(rowDiv);
        $(document).find('#portal-linkage-container').before(alertDiv);
    }
</script>
