<? require_once __DIR__.'/library.php' ?>
<? require_once __DIR__.'/file.from.github.php' ?>


<?
echo '<pre>';

$ballot_array = boletium_urna_into_json(INFO_SOURCE);

print_r($ballot_array);

//$targets = array("INFO","VOTA","GAP","SCUE","LOGD","ATUE","ALERTA","INITJE","ERRO","EXTERNO","VPP","WHAT");
$targets = array("Solicita digital","Foto do eleitor apresentada");

        
    foreach ( $targets as $keyword ) {
        
        $counter = 0;
        for ($x=1;isset($ballot_array[$x]);$x++) {
            
            //echo $ballot_array[$x].' '.$ballot_array[$x+1].'<br><br><br><br><br>';//.'<br>';//
                
                 if (strpos($ballot_array[$x].' '.$ballot_array[$x+1], $keyword ) !== false ) {
                        //echo 'true<br>';
                        //echo $ballot_array[$x].$ballot_array[$x+1]."<br>";
                        $counter++;
                        
                    }
                     
                 }
                 
    }


echo 'found : '. $counter;

echo '</pre>';

?>