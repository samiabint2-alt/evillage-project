<?php
	$connect = mysqli_connect('localhost', 'root', '', 'evillage', 3306)
    or die("Can not connect to DB");


	$results = mysqli_query( $connect, "SELECT * FROM products" )
		or die("Can not execute query");

	while( $rows = mysqli_fetch_array( $results ) ) {
		extract( $rows );
		


	}

    echo "<p><a href=index.html>Return to Main Page</a>";
?>