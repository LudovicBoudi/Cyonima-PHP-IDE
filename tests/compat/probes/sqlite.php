<?php

declare(strict_types=1);

$db = sqlite_open(':memory:');
sqlite_exec($db, 'CREATE TABLE items (id INTEGER)');
sqlite_exec($db, 'INSERT INTO items (id) VALUES (1)');
sqlite_exec($db, 'INSERT INTO items (id) VALUES (2)');
echo sqlite_query_int($db, 'SELECT count(*) FROM items'), "\n";
sqlite_close($db);
