<?php
$totalCases=(int)$pdo->query('SELECT COUNT(*) FROM accident_records')->fetchColumn();
$bounds=$pdo->query('SELECT MIN(accident_date) AS first_date,MAX(accident_date) AS last_date FROM accident_records')->fetch();
$today=new DateTimeImmutable('today');$currentMonth=$today->modify('first day of this month');$lastComplete=$currentMonth->modify('-1 month');
$selected=(int)($_GET['months']??12);if(!in_array($selected,[12,24,36,60,0],true))$selected=12;
$first=new DateTimeImmutable($bounds['first_date']?:$today->format('Y-m-d'));$dataEnd=new DateTimeImmutable($bounds['last_date']?:$today->format('Y-m-d'));
$chartEnd=$currentMonth;
$startMonth=$selected===0?$first->modify('first day of this month'):$chartEnd->modify('-'.($selected-1).' months');
if($startMonth<$first->modify('first day of this month'))$startMonth=$first->modify('first day of this month');
$q=$pdo->prepare("SELECT DATE_FORMAT(accident_date,'%Y-%m') month_key,COUNT(*) total FROM accident_records WHERE accident_date>=:start AND accident_date<:end GROUP BY month_key ORDER BY month_key");
$chartEndExclusive=$chartEnd->modify('+1 month');$q->execute(['start'=>$startMonth->format('Y-m-01'),'end'=>$chartEndExclusive->format('Y-m-01')]);$rawRows=$q->fetchAll();$counts=[];foreach($rawRows as $r)$counts[$r['month_key']]=(int)$r['total'];
$labels=[];$values=[];$cursor=$startMonth;while($cursor<=$chartEnd){$key=$cursor->format('Y-m');$labels[]=$cursor->format('Y-m').($key===$today->format('Y-m')?'*':'');$values[]=$counts[$key]??0;$cursor=$cursor->modify('+1 month');}
$qModel=$pdo->prepare("SELECT DATE_FORMAT(accident_date,'%Y-%m') month_key,COUNT(*) total FROM accident_records WHERE accident_date<:end GROUP BY month_key");$qModel->execute(['end'=>$currentMonth->format('Y-m-01')]);$modelCounts=[];foreach($qModel->fetchAll() as $r)$modelCounts[$r['month_key']]=(int)$r['total'];
$allMonths=[];$cursor=$first->modify('first day of this month');while($cursor<=$lastComplete){$allMonths[$cursor->format('Y-m')]=$modelCounts[$cursor->format('Y-m')]??0;$cursor=$cursor->modify('+1 month');}
// Count and coverage use completed calendar months only; the in-progress month is excluded from model fit.
$completeCaseTotal=array_sum($allMonths);$completeMonthCount=count($allMonths);$populatedMonths=count(array_filter($allMonths,static fn($n)=>$n>0));$enough=$completeMonthCount>=24&&$completeCaseTotal>=30;
$forecast=null;$mae=null;$evaluationN=0;
if($enough){$keys=array_keys($allMonths);$tail=array_slice($keys,-3);$forecast=array_sum(array_map(static fn($k)=>$allMonths[$k],$tail))/3;
    $testKeys=array_slice($keys,-6);$errors=[];foreach($testKeys as $testKey){$index=array_search($testKey,$keys,true);if($index!==false&&$index>=3){$prior=array_slice($keys,$index-3,3);$prediction=array_sum(array_map(static fn($k)=>$allMonths[$k],$prior))/3;$errors[]=abs($allMonths[$testKey]-$prediction);}}
    if($errors){$mae=array_sum($errors)/count($errors);$evaluationN=count($errors);}
}
$topMonth='—';$topMonthCases=0;foreach($allMonths as $month=>$n){if($n>$topMonthCases){$topMonth=$month;$topMonthCases=$n;}}
$chartLabels=$labels;$actualValues=$values;$forecastValues=array_fill(0,count($values),null);
if($enough&&$forecast!==null){$forecastMonth=$lastComplete->modify('+1 month');$chartLabels[]=$forecastMonth->format('Y-m').'*';$actualValues[]=null;$forecastValues[]=round($forecast,1);$anchorKey=$lastComplete->format('Y-m');$anchorIndex=array_search($anchorKey,array_map(static fn($v)=>substr($v,0,7),$chartLabels),true);if($anchorIndex!==false)$forecastValues[$anchorIndex]=$values[$anchorIndex]??($allMonths[$anchorKey]??0);}
?>
<section class="welcome-row"><div><div class="eyebrow"><span></span> ADVANCED ANALYTICS</div><h1>Tren &amp; Prediksi Kecelakaan</h1><p>Tren aktual dihitung dari catatan kecelakaan di database. Prediksi memakai baseline rata-rata bergerak 3 bulan hanya jika riwayat mencukupi.</p></div></section>
<div class="demo-notice"><span class="demo-notice-icon">ⓘ</span><div><strong>Data simulasi untuk prototipe</strong><p>Grafik dan analisis berasal dari database, tetapi datanya bukan catatan resmi perusahaan.</p></div></div>
<section class="panel filter-panel"><form method="get" class="filter-form trend-filter"><input type="hidden" name="page" value="trend-forecast"><label>Rentang grafik<select name="months"><option value="12" <?=$selected===12?'selected':''?>>12 bulan terakhir</option><option value="24" <?=$selected===24?'selected':''?>>24 bulan terakhir</option><option value="36" <?=$selected===36?'selected':''?>>36 bulan terakhir</option><option value="60" <?=$selected===60?'selected':''?>>60 bulan terakhir</option><option value="0" <?=$selected===0?'selected':''?>>Semua data</option></select></label><div class="filter-actions"><button class="button-primary">Terapkan</button></div></form></section>
<section class="risk-summary-grid trend-summary"><article class="risk-summary-card stat-green"><span>Total kecelakaan</span><strong><?=number_format($totalCases)?></strong><small>seluruh riwayat database</small></article><article class="risk-summary-card risk-low"><span>Bulan lengkap tersedia</span><strong><?=$completeMonthCount?></strong><small><?=$populatedMonths?> bulan memiliki kasus · sampai <?=e($lastComplete->format('M Y'))?></small></article><article class="risk-summary-card risk-high"><span>Bulan dengan kasus tertinggi</span><strong><?=number_format($topMonthCases)?></strong><small><?=e($topMonth)?></small></article></section>
<?php if(!$enough):?><div class="form-notice warning trend-warning"><strong>Data belum memadai untuk menampilkan prediksi.</strong><p>Baseline membutuhkan minimal 24 bulan kalender yang sudah lengkap dan minimal 30 kasus pada periode lengkap. Saat ini tersedia <?=$completeMonthCount?> bulan lengkap dan <?=number_format($completeCaseTotal)?> kasus pada bulan lengkap. Bulan yang sedang berjalan tidak dihitung.</p><p>Prediksi baru akan ditampilkan setelah syarat tersebut terpenuhi; tidak ada angka prediksi atau akurasi model yang direkayasa.</p></div><?php else:?><div class="form-notice success trend-model-note"><strong>Baseline statistik aktif: rata-rata bergerak 3 bulan.</strong><p>Perkiraan bulan berikutnya: <?=number_format($forecast,1)?> kasus. Evaluasi walk-forward pada <?=$evaluationN?> bulan terakhir menghasilkan MAE <?=number_format($mae,2)?> kasus per bulan. Ini indikator statistik, bukan kepastian kejadian.</p></div><?php endif;?>
<section class="panel recent-panel trend-panel">
    <div class="panel-heading trend-panel-heading">
        <div>
            <div class="panel-title-icon green-icon">⌁</div>
            <div>
                <h3>Tren kasus bulanan</h3>
                <p>Jumlah kecelakaan pada setiap bulan dalam rentang terpilih</p>
            </div>
        </div>
        <span class="trend-period-chip"><?=count($labels)?> bulan ditampilkan</span>
    </div>
    <div class="trend-chart-wrap">
        <canvas id="trendForecastChart" aria-label="Grafik jumlah kecelakaan aktual dan baseline prediksi per bulan" aria-describedby="trendChartNote"></canvas>
    </div>
    <div class="trend-chart-meta">
        <div class="trend-legend" aria-label="Keterangan grafik">
            <span><i class="trend-legend-swatch actual" aria-hidden="true"></i>Kasus aktual</span>
            <?php if ($enough): ?>
                <span><i class="trend-legend-swatch forecast" aria-hidden="true"></i>Baseline prediksi</span>
            <?php endif; ?>
        </div>
        <p id="trendChartNote">
            <?php if ($enough): ?>
                * Bulan bertanda bintang memuat estimasi; data bulan berjalan masih parsial.
            <?php else: ?>
                * Data bulan berjalan masih parsial dan dapat berubah.
            <?php endif; ?>
        </p>
    </div>
</section>
<script>window.k3TrendForecast=<?=json_encode(['labels'=>$chartLabels,'actual'=>$actualValues,'forecast'=>$forecastValues,'hasForecast'=>$enough],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;</script>
