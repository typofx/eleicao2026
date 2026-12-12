$targets = array("Aguardando digitação do identificador do eleitor","Identificador digitado pelo mesário foi:");
$targets_items = count($targets);

    $counter = 0;

    foreach ($ballot_array as $array_item) {
    foreach ($targets as $item) {
     if (str_contains($array_item, $item)) ${$item}++;
 }
        
    }
    

    for ($x=0;isset($ballot_array[$x]);$x=$x+2) {
        
    for ($y=0;isset($targets[$y]);$y++) {
        
            if ((str_contains($ballot_array[$x], $targets[$y])) && (str_contains($ballot_array[$x+1], $targets[$y+1]))) {
            
                    $array_source[] = trim($ballot_array[$x]).' '.trim($ballot_array[$x+1]);
                    echo trim($ballot_array[$x]).' '.trim($ballot_array[$x+1]).'<br><br>';
                    $counter++;
                }
                
            }
            }

echo 'found : '. $counter.'<br>';

foreach ($targets as $item) {echo $item .' : '.${$item}.'<br>'; }




    function count_group_of3 ($_array,$_group){
    $counter = 1;

    for ($x=0;isset($ballot_array[$x]);$x++) {
        
            if ( (str_contains($ballot_array[$x], $group1[0])) && (str_contains($ballot_array[$x+1], $group1[1])) && (str_contains($ballot_array[$x+2], $group1[2]))) {
            
                    $array_source[] = trim($ballot_array[$x]).' '.trim($ballot_array[$x+1]).' '.trim($ballot_array[$x+2]);
                    echo $counter.' : (i) '.trim($ballot_array[$x]).' / '.trim($ballot_array[$x+1]).' / '.trim($ballot_array[$x+2]).' (f)<br><br>';
                    $counter++;
                }
    }
    
    }