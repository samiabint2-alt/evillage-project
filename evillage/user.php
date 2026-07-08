<?php
	$connect = mysqli_connect('localhost', 'root', '', 'evillage', 3306)
    or die("Can not connect to DB");


	$results = mysqli_query( $connect, "SELECT * FROM users" )
		or die("Can not execute query");

	
    

?>