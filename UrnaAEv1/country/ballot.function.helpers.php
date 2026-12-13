<?
    function count_item ($_array,$_item) {
    
    for ($x=0;isset($_array[$x]);$x++) {
            
            if ((str_contains($_array[$x],$_item))) {
                    $_new_array[] = $_array[$x];

                } 
                
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
    
    }

    function count_couple ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+1]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) ) {
            if ($_debugger != null) echo $_array[$x].' '.$_array[$x+1].'<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }

    function count_group_of3 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+2]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2])) ) {
            //echo $_array[$x].' '.$_array[$x+1].' '.$_array[$x+2].'<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }

    function count_group_of4 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+3]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2]))  && (str_contains($_array[$x+3],$_group[3]))) {
            //echo $_array[$x].' '.$_array[$x+1].' '.$_array[$x+2].'<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' '.trim($_array[$x+3]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }



    function count_group_of5 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+4]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2]))
             && (str_contains($_array[$x+3],$_group[3]))  && (str_contains($_array[$x+4],$_group[4])) ) {
            if ($_debugger != null) echo $_array[$x].'<br>'.$_array[$x+1].'<br>'.$_array[$x+2].'<br>'.$_array[$x+3].'<br>'.$_array[$x+4].'(f)<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' '.trim($_array[$x+3]).' '.trim($_array[$x+4]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }

    function count_group_of6 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+5]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2]))
             && (str_contains($_array[$x+3],$_group[3])) && (str_contains($_array[$x+4],$_group[4]))  && (str_contains($_array[$x+5],$_group[5])) ) {
            if ($_debugger != null) echo $_array[$x].'<br>'.$_array[$x+1].'<br>'.$_array[$x+2].'<br>'.$_array[$x+3].'<br>'.$_array[$x+4].'<br>'.$_array[$x+5].'(f)<br>';
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' '.trim($_array[$x+3]).' '.trim($_array[$x+4]).' '.trim($_array[$x+5]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }


    function count_perfect10 ($_array,$_group,$_debugger = null){

    for ($x=0;isset($_array[$x+5]);$x++) {
        if ((str_contains($_array[$x],$_group[0])) && (str_contains($_array[$x+1],$_group[1])) && (str_contains($_array[$x+2],$_group[2]))
             && (str_contains($_array[$x+3],$_group[3])) && (str_contains($_array[$x+4],$_group[4]))  && (str_contains($_array[$x+5],$_group[5]))
             && (str_contains($_array[$x+6],$_group[6])) && (str_contains($_array[$x+7],$_group[7]))  && (str_contains($_array[$x+8],$_group[8]))
             && (str_contains($_array[$x+9],$_group[9])) ) {
                 
            if ($_debugger != null) echo '(i) '.$_array[$x].'<br>'.$_array[$x+1].'<br>'.$_array[$x+2].'<br>'.$_array[$x+3].'<br>'.$_array[$x+4].'<br>'.$_array[$x+5].
                $_array[$x+6].$_array[$x+7].$_array[$x+8].$_array[$x+9].'(f)<br>';
                
            $_new_array[] = trim($_array[$x]).' '.trim($_array[$x+1]).' '.trim($_array[$x+2]).' '.trim($_array[$x+3]).' '.trim($_array[$x+4]).' '.trim($_array[$x+5]).' '.trim($_array[$x+6]).' '.trim($_array[$x+7]).' '.trim($_array[$x+8]).' '.trim($_array[$x+9]);
        }
            
    } if (isset($_new_array)) return (int)count($_new_array); else return 0;
        
    }
?>
