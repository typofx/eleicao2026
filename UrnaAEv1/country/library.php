<?
    function boletium_urna_into_json($_file) {
        //$_list_dirty = array("VOTA","GAP","SCUE","LOGD","ATUE","ALERTA","INITJE","ERRO","EXTERNO","VPP","WHAT",'::');
        $_list_punctuation = array("::",",");
        $_list_bullets = array("●●","●",);

        $_file = str_replace($_list_punctuation, ';', $_file);
        $_file = str_replace("\t", '●', $_file);
        $_file = str_replace(PHP_EOL,','."\n", $_file);
        $_file = str_replace($_list_bullets,',', $_file);
        $_file = explode(',', $_file);
        
        
        for ($x=4;isset($_file[$x]) && isset($_file[$x+5]);$x=$x+6)
                $_array[] = $_file[$x].' '.$_file[$x+1].' '.$_file[$x+3].' '.$_file[$x+5].' '.$_file[$x+4];
    return $_array;

    }
    
?>


