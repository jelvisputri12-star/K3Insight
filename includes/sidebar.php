
        <nav class="navigation" aria-label="Navigasi utama">
            <p class="nav-label">OVERVIEW</p>

            <a href="?page=dashboard" aria-label="Dashboard" title="Dashboard"
               class="nav-link <?= $page === 'dashboard' ? 'active' : '' ?>">
                <span class="nav-icon">⌂</span>
                <span>Dashboard</span>
            </a>

            <p class="nav-label nav-label-space">SAFETY DATA</p>
            <a href="?page=data-kecelakaan" aria-label="Data Kecelakaan" title="Data Kecelakaan"
               class="nav-link <?= $page === 'data-kecelakaan' ? 'active' : '' ?>">
                <span class="nav-icon">▤</span>
                <span>Data Kecelakaan</span>
            </a>
            <a href="?page=analisis-risiko" aria-label="Analisis Risiko" title="Analisis Risiko"
               class="nav-link <?= $page === 'analisis-risiko' ? 'active' : '' ?>">
                <span class="nav-icon">▥</span>
                <span>Analisis Risiko</span>
            </a>

            <p class="nav-label nav-label-space">RISK MANAGEMENT</p>
            <a href="?page=risk-assessment" aria-label="Risk Assessment" title="Risk Assessment" class="nav-link <?= $page === 'risk-assessment' ? 'active' : '' ?>">
                <span class="nav-icon">⚠</span>
                <span>Risk Assessment</span>
            </a>
            <a href="?page=risk-matrix" aria-label="Risk Matrix" title="Risk Matrix" class="nav-link <?= $page === 'risk-matrix' ? 'active' : '' ?>">
                <span class="nav-icon">▦</span>
                <span>Risk Matrix</span>
            </a>

            <p class="nav-label nav-label-space">INCIDENT MANAGEMENT</p>
            <a href="?page=investigations" aria-label="Investigasi" title="Investigasi" class="nav-link <?= $page === 'investigations' ? 'active' : '' ?>">
                <span class="nav-icon">⌕</span>
                <span>Investigasi</span>
            </a>
            <a href="?page=capa" aria-label="Tindakan CAPA" title="Tindakan CAPA" class="nav-link <?= $page === 'capa' ? 'active' : '' ?>">
                <span class="nav-icon">✓</span>
                <span>Tindakan CAPA</span>
            </a>

            <p class="nav-label nav-label-space">SAFETY MONITORING</p>
            <a href="?page=inspections" aria-label="Inspeksi K3" title="Inspeksi K3" class="nav-link <?= $page === 'inspections' ? 'active' : '' ?>"><span class="nav-icon">⌕</span><span>Inspeksi K3</span></a>
            <a href="?page=checklists" aria-label="Checklist" title="Checklist" class="nav-link <?= $page === 'checklists' ? 'active' : '' ?>"><span class="nav-icon">☷</span><span>Checklist</span></a>
            <a href="?page=trainings" aria-label="Pelatihan K3" title="Pelatihan K3" class="nav-link <?= $page === 'trainings' ? 'active' : '' ?>"><span class="nav-icon">♧</span><span>Pelatihan K3</span></a>

            <p class="nav-label nav-label-space">REPORTS</p>
            <a href="?page=reports" aria-label="Laporan" title="Laporan" class="nav-link <?= $page === 'reports' ? 'active' : '' ?>"><span class="nav-icon">▤</span><span>Laporan</span></a>
            <a href="?page=trend-forecast" aria-label="Tren dan Prediksi" title="Tren dan Prediksi" class="nav-link <?= $page === 'trend-forecast' ? 'active' : '' ?>"><span class="nav-icon">⌁</span><span>Tren &amp; Prediksi</span></a>

            <?php if (has_role(['administrator'])): ?>
            <p class="nav-label nav-label-space">SYSTEM</p>
            <a href="?page=users" aria-label="Manajemen Pengguna" title="Manajemen Pengguna" class="nav-link <?= $page === 'users' ? 'active' : '' ?>">
                <span class="nav-icon">♙</span>
                <span>Manajemen Pengguna</span>
            </a>
            <?php endif; ?>

        </nav>

        <div class="sidebar-bottom">
            <div class="safety-card">
                <div class="safety-symbol">✦</div>
                <strong>Utamakan Keselamatan</strong>
                <p>Kenali risiko hari ini untuk lingkungan kerja yang lebih aman.</p>
            </div>
            <div class="sidebar-user">
                <span><?= e(current_user()['full_name'] ?? '') ?> · <?= e(current_user()['role_name'] ?? '') ?></span>
                <form action="logout.php" method="post"><?= csrf_field() ?><button type="submit">Keluar</button></form>
            </div>
            <div class="sidebar-version">K3 Insight <span>v1.0</span></div>
        </div>
    </aside>
