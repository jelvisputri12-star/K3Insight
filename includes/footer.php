
</div>

<dialog class="app-confirm-dialog" id="appConfirmDialog" aria-labelledby="appConfirmTitle">
    <form method="dialog" class="app-confirm-card">
        <div class="panel-title-icon yellow-icon">!</div>
        <h2 id="appConfirmTitle">Konfirmasi tindakan</h2>
        <p id="appConfirmMessage">Apakah Anda yakin?</p>
        <div class="form-actions"><button type="button" class="button-secondary" data-confirm-cancel>Batal</button><button type="button" class="button-danger" data-confirm-accept>Lanjutkan</button></div>
    </form>
</dialog>

<script src="assets/js/app.js?v=<?= (int)filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</body>
</html>
