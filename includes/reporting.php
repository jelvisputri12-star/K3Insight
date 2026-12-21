<?php
function report_definitions(): array
{
    return [
    'accidents'=>['title'=>'Laporan Kecelakaan','simulated'=>true,'date'=>'a.accident_date','category'=>'a.severity','category_title'=>'Keparahan','sql'=>'SELECT a.accident_date AS `Tanggal`,s.sector_name AS `Sektor`,r.region_name AS `Wilayah`,a.accident_type AS `Jenis kecelakaan`,a.severity AS `Keparahan`,a.description AS `Deskripsi` FROM accident_records a LEFT JOIN sectors s ON s.id=a.sector_id LEFT JOIN regions r ON r.id=a.region_id'],
    'risks'=>['title'=>'Laporan Risk Assessment','date'=>'ra.review_date','category'=>'ra.risk_level','category_title'=>'Tingkat risiko','sql'=>'SELECT ra.activity_name AS `Aktivitas`,ra.hazard_source AS `Sumber bahaya`,ra.potential_consequence AS `Dampak potensial`,ra.likelihood AS `Likelihood`,ra.impact AS `Impact`,ra.risk_score AS `Skor risiko`,ra.risk_level AS `Tingkat risiko`,ra.mitigation_status AS `Status mitigasi`,ra.responsible_person AS `Penanggung jawab`,ra.review_date AS `Tanggal tinjau` FROM risk_assessments ra'],
    'inspections'=>['title'=>'Laporan Inspeksi K3','date'=>'i.inspection_datetime','category'=>'i.status','category_title'=>'Status','sql'=>'SELECT i.inspection_datetime AS `Waktu`,i.location AS `Lokasi`,i.inspector_name AS `Pemeriksa`,i.status AS `Status`,f.checklist_label AS `Temuan`,f.condition_status AS `Kondisi`,f.priority AS `Prioritas`,f.finding_description AS `Deskripsi temuan` FROM inspections i LEFT JOIN inspection_findings f ON f.inspection_id=i.id'],
    'investigations'=>['title'=>'Laporan Investigasi','date'=>'iv.created_at','category'=>'iv.status','category_title'=>'Status','sql'=>'SELECT iv.created_at AS `Dibuat`,a.accident_date AS `Tanggal kecelakaan`,a.accident_type AS `Jenis kecelakaan`,iv.cause_category AS `Kategori penyebab`,iv.direct_cause AS `Penyebab langsung`,iv.indirect_cause AS `Penyebab tidak langsung`,iv.root_cause AS `Akar penyebab`,iv.status AS `Status`,iv.conclusion AS `Kesimpulan` FROM investigations iv JOIN accident_records a ON a.id=iv.accident_record_id'],
    'capa'=>['title'=>'Laporan CAPA','date'=>'c.start_date','category'=>'c.status','category_title'=>'Status','sql'=>'SELECT c.action_description AS `Tindakan`,c.responsible_person AS `Penanggung jawab`,c.start_date AS `Tanggal mulai`,c.due_date AS `Tenggat`,c.priority AS `Prioritas`,CASE WHEN c.status<>\'Selesai\' AND c.due_date<CURDATE() THEN \'Terlambat\' ELSE c.status END AS `Status`,c.progress_note AS `Catatan progres`,COALESCE(i.location,ra.activity_name,a.accident_type,\'Umum\') AS `Sumber` FROM capa_actions c LEFT JOIN investigations iv ON iv.id=c.investigation_id LEFT JOIN accident_records a ON a.id=iv.accident_record_id LEFT JOIN risk_assessments ra ON ra.id=c.risk_assessment_id LEFT JOIN inspection_findings f ON f.id=c.inspection_finding_id LEFT JOIN inspections i ON i.id=f.inspection_id'],
    'trainings'=>['title'=>'Laporan Pelatihan K3','date'=>'t.scheduled_at','category'=>'t.status','category_title'=>'Status','sql'=>'SELECT t.training_name AS `Nama pelatihan`,t.scheduled_at AS `Jadwal`,t.location AS `Lokasi`,t.status AS `Status`,p.participant_name AS `Peserta`,p.participant_role AS `Peran`,p.attendance_status AS `Kehadiran`,p.completion_status AS `Penyelesaian`,p.result_note AS `Catatan hasil` FROM trainings t LEFT JOIN training_participants p ON p.training_id=t.id']
    ];
}
function report_filters(array $def, array $input): array
{
    $from=trim((string)($input['from']??''));
    $to=trim((string)($input['to']??''));
    $category=trim((string)($input['category']??''));
    foreach(['from'=>&$from,'to'=>&$to] as $key=>&$value){
        if($value!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)||!checkdate((int)substr($value,5,2),(int)substr($value,8,2),(int)substr($value,0,4))))$value='';
    }
    unset($value);
    if($from!==''&&$to!==''&&$from>$to){
        $tmp=$from;
        $from=$to;
        $to=$tmp;
    }
    $where=[];
    $params=[];
    if($from!==''){
        $where[]=$def['date'].'>=:date_from';
        $params['date_from']=$from;
    }
    if($to!==''){
        $where[]=$def['date'].'<DATE_ADD(:date_to,INTERVAL 1 DAY)';
        $params['date_to']=$to;
    }
    if($category!==''&&isset($def['category'])){
        $where[]=$def['category'].'=:category';
        $params['category']=$category;
    }
    return [$where?' WHERE '.implode(' AND ',$where):'',$params,['from'=>$from,'to'=>$to,'category'=>$category]];
}
function report_rows(PDO $pdo,string $key,array $input): array
{
    $defs=report_definitions();
    if(!isset($defs[$key]))$key='accidents';
    $def=$defs[$key];
    [$where,$params,$filters]=report_filters($def,$input);
    $order=match($key){
        'accidents'=>'a.accident_date DESC,a.id DESC','risks'=>'ra.risk_score DESC,ra.id DESC','inspections'=>'i.inspection_datetime DESC,i.id DESC,f.id DESC','investigations'=>'iv.created_at DESC,iv.id DESC','capa'=>'c.due_date ASC,c.id DESC',default=>'t.scheduled_at DESC,t.id DESC,p.id DESC'}
    ;
    $q=$pdo->prepare($def['sql'].$where.' ORDER BY '.$order);
    $q->execute($params);
    return [$q->fetchAll(),$filters,$def];
}
function report_category_options(PDO $pdo,string $key): array
{
    $q=match($key){
        'accidents'=>$pdo->query('SELECT DISTINCT severity AS value FROM accident_records ORDER BY value'),'risks'=>$pdo->query('SELECT DISTINCT risk_level AS value FROM risk_assessments ORDER BY value'),'inspections'=>$pdo->query('SELECT DISTINCT status AS value FROM inspections ORDER BY value'),'investigations'=>$pdo->query('SELECT DISTINCT status AS value FROM investigations ORDER BY value'),'capa'=>$pdo->query('SELECT DISTINCT status AS value FROM capa_actions ORDER BY value'),'trainings'=>$pdo->query('SELECT DISTINCT status AS value FROM trainings ORDER BY value'),default=>false}
    ;
    return $q?$q->fetchAll(PDO::FETCH_COLUMN):[];
}
function report_pdf_escape(string $value): string
{
    $value=preg_replace('/[\r\n\t]+/',' ',$value)??$value;
    if(function_exists('iconv')){
        $converted=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$value);
        if($converted!==false)$value=$converted;
    }
    return str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$value);
}
function report_pdf(array $rows,string $title,array $filters,bool $simulated=false): string
{
    $headers=$rows?array_keys($rows[0]):['Informasi'];
    $columnCount=count($headers);
    $weights=[];
    foreach($headers as $header){
        $h=strtolower((string)$header);
        $weights[]=preg_match('/deskripsi|catatan|kesimpulan|penyebab|dampak|temuan|tindakan|aktivitas|sumber bahaya/',$h)?2.1:(preg_match('/nama|jenis|lokasi|sektor|wilayah|peserta|sumber|pemeriksa/',$h)?1.45:1.0);
    }
    $tableX=30;
    $tableWidth=782;
    $weightTotal=array_sum($weights);
    $widths=array_map(static fn($weight)=>$tableWidth*$weight/$weightTotal,$weights);
    $pages=[];
    $stream='';
    $pageNumber=0;
    $cursorY=0;
    $rowIndex=0;
    $text=static function(float $x,float $y,string $value,float $size=8,bool $bold=false,array $color=[0.16,0.22,0.20]): string {
        $rgb=implode(' ',array_map(static fn($c)=>number_format($c,3,'.',''),$color));
        return $rgb." rg\nBT /F".($bold?'2':'1')." ".number_format($size,1,'.','')." Tf 1 0 0 1 ".number_format($x,2,'.','')." ".number_format($y,2,'.','')." Tm (".report_pdf_escape($value).") Tj ET\n";
    }
    ;
    $rect=static function(float $x,float $y,float $w,float $h,array $color): string {
        return implode(' ',array_map(static fn($c)=>number_format($c,3,'.',''),$color))." rg\n".number_format($x,2,'.','')." ".number_format($y,2,'.','')." ".number_format($w,2,'.','')." ".number_format($h,2,'.','')." re f\n";
    }
    ;
    $drawTableHeader=function(float $top)use(&$stream,$headers,$widths,$tableX,$rect,$text):float{
        $height=25;
        $stream.=$rect($tableX,$top-$height,array_sum($widths),$height,[0.03,0.43,0.30]);
        $x=$tableX;
        foreach($headers as $i=>$header){
            $label=wordwrap((string)$header,max(8,(int)floor(($widths[$i]-10)/4.2)),"\n",true);
            $stream.=$text($x+5,$top-16,explode("\n",$label)[0],7.5,true,[1,1,1]);
            $x+=$widths[$i];
        }
        $stream.="0.78 0.84 0.80 RG 0.5 w\n".$tableX.' '.number_format($top-$height,2,'.','').' '.number_format(array_sum($widths),2,'.','').' '.$height." re S\n";
        return $top-$height;
    }
    ;
    $startPage=function()use(&$pages,&$stream,&$pageNumber,&$cursorY,$title,$filters,$rows,$simulated,$tableX,$tableWidth,$rect,$text,$drawTableHeader):void{
        if($pageNumber>0){
            $stream.="0.83 0.87 0.84 RG 0.5 w 30 38 m 812 38 l S\n".$text(30,24,'K3 Insight  |  Data bersumber dari database',7,false,[0.42,0.49,0.45]).$text(720,24,'Halaman '.$pageNumber.' / [[TOTAL]]',7,false,[0.42,0.49,0.45]);
            $pages[]=$stream;
        }
        $pageNumber++;
        $stream="";
        $stream.=$rect(0,535,842,60,[0.02,0.42,0.29]);
        $stream.=$text(32,568,'K3 INSIGHT  /  SAFETY MANAGEMENT',8,true,[0.78,0.94,0.85]);
        $stream.=$text(32,546,$title,17,true,[1,1,1]);
        if($pageNumber===1){
            $stream.=$text(630,568,'DIBUAT',7,true,[0.78,0.94,0.85]);
            $stream.=$text(630,550,date('d M Y, H:i'),9,true,[1,1,1]);
            if($simulated)$stream.=$text(730,568,'DATA SIMULASI',7,true,[1,0.87,0.46]);
            $stream.=$rect($tableX,482,$tableWidth,37,[0.94,0.97,0.95]);
            $period=($filters['from']?:'Awal'). ' s.d. '.($filters['to']?:'Akhir');
            $category=$filters['category']?:'Semua';
            $stream.=$text(42,504,'PERIODE',7,true,[0.25,0.43,0.34]).$text(104,504,$period,8,false).$text(330,504,'KATEGORI',7,true,[0.25,0.43,0.34]).$text(400,504,$category,8,false).$text(646,504,'JUMLAH BARIS',7,true,[0.25,0.43,0.34]).$text(740,504,(string)count($rows),9,true,[0.03,0.43,0.30]);
            $cursorY=$drawTableHeader(462);
        }
        else{
            $stream.=$text(32,518,'Lanjutan laporan  |  Data yang sama, header tabel diulang',8,false,[0.42,0.49,0.45]);
            $cursorY=$drawTableHeader(500);
        }
    }
    ;
    $startPage();
    if(!$rows){
        $stream.=$rect($tableX,$cursorY-40,$tableWidth,40,[0.97,0.98,0.97]);
        $stream.=$text($tableX+12,$cursorY-25,'Tidak ada data untuk filter yang dipilih.',9,false,[0.42,0.49,0.45]);
        $cursorY-=40;
    }
    foreach($rows as $row){
        $cellLines=[];
        $maxLines=1;
        foreach($headers as $i=>$header){
            $value=preg_replace('/\s+/u',' ',(string)($row[$header]??'—'))??(string)($row[$header]??'—');
            if(function_exists('iconv')){
                $converted=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$value);
                if($converted!==false)$value=$converted;
            }
            $chars=max(7,(int)floor(($widths[$i]-10)/4.0));
            $lines=explode("\n",wordwrap($value,$chars,"\n",true));
            $cellLines[]=$lines;
            $maxLines=max($maxLines,count($lines));
        }
        $rowIndex++;
        $background=$rowIndex%2===0?[0.95,0.975,0.955]:[1,1,1];
        $lineOffset=0;
        while($lineOffset<$maxLines){
            $available=(int)floor(($cursorY-58)/9);
            if($available<1){
                $startPage();
                $available=(int)floor(($cursorY-58)/9);
            }
            $segmentLines=min($available,$maxLines-$lineOffset);
            $rowHeight=max(25,$segmentLines*9+10);
            if($cursorY-$rowHeight<48){
                $startPage();
                continue;
            }
            $stream.=$rect($tableX,$cursorY-$rowHeight,$tableWidth,$rowHeight,$background);
            $x=$tableX;
            foreach($headers as $i=>$header){
                $value=(string)($row[$header]??'');
                $color=[0.16,0.22,0.20];
                $h=strtolower((string)$header);
                if(preg_match('/keparahan|prioritas|kondisi/',$h)){
                    $v=strtolower($value);
                    $color=str_contains($v,'berat')||str_contains($v,'tinggi')||str_contains($v,'tidak aman')?[0.72,0.20,0.16]:(str_contains($v,'sedang')?[0.61,0.43,0.02]:[0.05,0.46,0.29]);
                }
                $visibleLines=array_slice($cellLines[$i],$lineOffset,$segmentLines);
                foreach($visibleLines as $lineNo=>$line){
                    $stream.=$text($x+5,$cursorY-14-($lineNo*9),$line,7.1,false,$color);
                }
                $stream.="0.82 0.87 0.83 RG 0.35 w\n".number_format($x,2,'.','').' '.number_format($cursorY-$rowHeight,2,'.','').' '.number_format($widths[$i],2,'.','').' '.number_format($rowHeight,2,'.','')." re S\n";
                $x+=$widths[$i];
            }
            $cursorY-=$rowHeight;
            $lineOffset+=$segmentLines;
        }
    }
    $stream.="0.83 0.87 0.84 RG 0.5 w 30 38 m 812 38 l S\n".$text(30,24,'K3 Insight  |  Data bersumber dari database',7,false,[0.42,0.49,0.45]).$text(720,24,'Halaman '.$pageNumber.' / [[TOTAL]]',7,false,[0.42,0.49,0.45]);
    $pages[]=$stream;
    $totalPages=count($pages);
    $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>'];
    $pageRefs=[];
    $fontRegular=3+($totalPages*2);
    $fontBold=$fontRegular+1;
    foreach($pages as $i=>$pageStream){
        $pageId=3+$i*2;
        $contentId=$pageId+1;
        $pageStream=str_replace('[[TOTAL]]',(string)$totalPages,$pageStream);
        $objects[$pageId]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 '.$fontRegular.' 0 R /F2 '.$fontBold.' 0 R >> >> /Contents '.$contentId.' 0 R >>';
        $objects[$contentId]='<< /Length '.strlen($pageStream).">>\nstream\n".$pageStream.'endstream';
        $pageRefs[]=$pageId.' 0 R';
    }
    $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$pageRefs).'] /Count '.$totalPages.' >>';
    $objects[$fontRegular]='<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>';
    $objects[$fontBold]='<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold /Encoding /WinAnsiEncoding >>';
    ksort($objects);
    $pdf="%PDF-1.4\n";
    $offsets=[0];
    $max=max(array_keys($objects));
    for($i=1;
    $i<=$max;
    $i++){
        $offsets[$i]=strlen($pdf);
        $pdf.=$i." 0 obj\n".($objects[$i]??'null')."\nendobj\n";
    }
    $xref=strlen($pdf);
    $pdf.="xref\n0 ".($max+1)."\n0000000000 65535 f \n";
    for($i=1;
    $i<=$max;
    $i++)$pdf.=sprintf('%010d 00000 n ',$offsets[$i])."\n";
    $pdf.="trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
    return $pdf;
}
function report_xlsx(array $rows,string $title,array $filters,bool $simulated=false): string
{
    if(!class_exists('ZipArchive'))throw new RuntimeException('Ekspor Excel memerlukan ekstensi PHP ZipArchive.');
    $headers=$rows?array_keys($rows[0]):['Informasi'];
    $columnCount=count($headers);
    $lastColumn='';
    $n=$columnCount;
    while($n>0){
        $n--;
        $lastColumn=chr(65+($n%26)).$lastColumn;
        $n=intdiv($n,26);
    }
    $xmlEscape=static fn($v)=>htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8');
    $columnLetter=static function(int $index):string{
        $out='';
        while($index>0){
            $index--;
            $out=chr(65+$index%26).$out;
            $index=intdiv($index,26);
        }
        return $out;
    }
    ;
    $inline=static function(string $cell,string $value,int $style=0)use($xmlEscape):string{
        return '<c r="'.$cell.'" t="inlineStr"'.($style?' s="'.$style.'"':'').'><is><t xml:space="preserve">'.$xmlEscape($value).'</t></is></c>';
    }
    ;
    $rowsXml=[];
    $rowsXml[]='<row r="1" ht="30" customHeight="1">'.$inline('A1',$title,1).'</row>';
    $rowsXml[]='<row r="2">'.$inline('A2','Dibuat').$inline('B2',date('Y-m-d H:i')).'</row>';
    $rowsXml[]='<row r="3">'.$inline('A3','Periode').$inline('B3',($filters['from']?:'Semua tanggal').' s.d. '.($filters['to']?:'Semua tanggal')).$inline('C3','Kategori').$inline('D3',$filters['category']?:'Semua').$inline('E3','Jumlah baris').$inline('F3',(string)count($rows)).'</row>';
    if($simulated)$rowsXml[]='<row r="4" ht="22" customHeight="1">'.$inline('A4','DATA SIMULASI - Untuk keperluan prototipe',5).'</row>';
    else $rowsXml[]='<row r="4" ht="8" customHeight="1"/>';
    $headCells='';
    foreach($headers as $i=>$header)$headCells.=$inline($columnLetter($i+1).'5',(string)$header,2);
    $rowsXml[]='<row r="5" ht="28" customHeight="1">'.$headCells.'</row>';
    foreach($rows as $rowIndex=>$row){
        $excelRow=$rowIndex+6;
        $cells='';
        $zebra=$rowIndex%2===1?4:3;
        foreach($headers as $i=>$header){
            $value=(string)($row[$header]??'');
            $reference=$columnLetter($i+1).$excelRow;
            if(in_array($header,['Likelihood','Impact','Skor risiko'],true)&&is_numeric($value))$cells.='<c r="'.$reference.'" s="'.$zebra.'"><v>'.(float)$value.'</v></c>';
            else $cells.=$inline($reference,$value,$zebra);
        }
        $rowsXml[]='<row r="'.$excelRow.'">'.$cells.'</row>';
    }
    if(!$rows){
        $rowsXml[]='<row r="6">'.$inline('A6','Tidak ada data untuk filter yang dipilih.').'</row>';
    }
    $columnXml='';
    foreach($headers as $i=>$header){
        $max=mb_strwidth((string)$header,'UTF-8');
        foreach(array_slice($rows,0,250) as $row)$max=max($max,mb_strwidth((string)($row[$header]??''),'UTF-8'));
        $width=max(13,min(42,$max+2));
        $columnXml.='<col min="'.($i+1).'" max="'.($i+1).'" width="'.$width.'" customWidth="1"/>';
    }
    $lastRow=max(5,count($rows)+5);
    $mergeCount=$simulated?2:1;
    $merges='<mergeCell ref="A1:'.$lastColumn.'1"/>'.($simulated?'<mergeCell ref="A4:'.$lastColumn.'4"/>':'');
    $sheet='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheetViews><sheetView workbookViewId="0"><pane ySplit="5" topLeftCell="A6" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="18"/><cols>'.$columnXml.'</cols><sheetData>'.implode('',$rowsXml).'</sheetData><autoFilter ref="A5:'.$lastColumn.$lastRow.'"/><mergeCells count="'.$mergeCount.'">'.$merges.'</mergeCells><pageMargins left="0.3" right="0.3" top="0.5" bottom="0.5" header="0.2" footer="0.2"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0" paperSize="9"/></worksheet>';
    $styles='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="4"><font><sz val="10"/><name val="Times New Roman"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="16"/><name val="Times New Roman"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="10"/><name val="Times New Roman"/></font><font><b/><color rgb="FF087B54"/><sz val="10"/><name val="Times New Roman"/></font></fonts><fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF087B54"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF1F6F2"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFDCE5DF"/></left><right style="thin"><color rgb="FFDCE5DF"/></right><top style="thin"><color rgb="FFDCE5DF"/></top><bottom style="thin"><color rgb="FFDCE5DF"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" applyAlignment="1"><alignment vertical="center"/></xf><xf numFmtId="0" fontId="2" fillId="2" borderId="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="3" borderId="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="3" fillId="3" borderId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    $workbook='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Laporan" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $tempDirectory=sys_get_temp_dir();
    if(!is_dir($tempDirectory)||!is_writable($tempDirectory))$tempDirectory=__DIR__.'/..';
    $tmp=tempnam($tempDirectory,'k3xlsx_');
    if($tmp===false)throw new RuntimeException('File sementara Excel tidak dapat dibuat.');
    $zip=new ZipArchive();
    $opened=$zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    if($opened!==true){
        @unlink($tmp);
        throw new RuntimeException('Workbook Excel tidak dapat disiapkan.');
    }
    $zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>');
    $zip->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml',$workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
    $zip->addFromString('xl/styles.xml',$styles);
    $zip->addFromString('docProps/core.xml','<?xml version="1.0" encoding="UTF-8"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>'.$xmlEscape($title).'</dc:title><dc:creator>K3 Insight</dc:creator></cp:coreProperties>');
    $zip->close();
    $binary=file_get_contents($tmp);
    @unlink($tmp);
    if($binary===false)throw new RuntimeException('Workbook Excel gagal dibaca.');
    return $binary;
}
