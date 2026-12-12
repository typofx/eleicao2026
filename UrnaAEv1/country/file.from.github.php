<?
echo '<pre>';
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'https://raw.githubusercontent.com/typofx/eleicao2026/refs/heads/main/BR/AC/Acrel%C3%A2ndia/0008/0008.dat');
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
$data = curl_exec($ch); 
curl_close($ch);

DEFINE('INFO_SOURCE',$data); 
echo '</pre>';
?>

<?
/*
https://github.com/typofx/eleicao2026/blob/main/BR/AC/Acrel%C3%A2ndia/0008/0008.dat

https://raw.githubusercontent.com/typofx/eleicao2026/master/BR/AC/Capixaba/0002/0065.dat

https://raw.githubusercontent.com/typofx/eleicao2026/master/BR/AC/Acrel%C3%A2ndia/0008/0008.dat

https://raw.githubusercontent.com/typofx/eleicao2026/master/BR/AC/Brasiléia/0006/0001.dat


https://github.com/typofx/eleicao2026/blob/main/BR/SP/S%C3%A3o%20Vicente/0340/0114.dat



https://raw.githubusercontent.com/typofx/eleicao2026/refs/heads/main/BR/AC/Acrel%C3%A2ndia/0008/0008.dat

https://raw.githubusercontent.com/typofx/eleicao2026/refs/heads/main/BR/AC/Assis%20Brasil/0006/0027.dat


1 - 1000
1 - 1000
*/
?>