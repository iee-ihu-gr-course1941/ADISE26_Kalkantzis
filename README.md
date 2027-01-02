# ADISE26_Kalkantzis

Web API για το επιτραπέζιο Onitama, γραμμένο σε PHP με βάση δεδομένων MySQL.

## Τοπική υλοποίηση

Χρειάζονται Apache, PHP 8 και MariaDB/MySQL. Σε Debian/Ubuntu:

```
sudo apt install apache2 php libapache2-mod-php php-mysql mariadb-server
```

1. Κατεβάστε το repository:
   ```
   git clone https://github.com/iee-ihu-gr-course1941/ADISE26_Kalkantzis.git
   ```
2. Δημιουργήστε το αρχείο `/etc/apache2/conf-available/onitama.conf`, βάζοντας το δικό σας path:
   ```
   Alias /onitama /path/to/ADISE26_Kalkantzis/public
   <Directory /path/to/ADISE26_Kalkantzis/public>
       AllowOverride All
       Require all granted
   </Directory>
   ```
3. Ενεργοποιήστε το:
   ```
   sudo a2enconf onitama
   sudo systemctl reload apache2
   ```
4. Δημιουργήστε τη βάση και τον χρήστη της, μέσα από το `sudo mariadb`:
   ```sql
   CREATE DATABASE onitama CHARACTER SET utf8 COLLATE utf8_bin;
   CREATE USER 'onitama'@'localhost' IDENTIFIED BY 'your_password';
   GRANT ALL PRIVILEGES ON onitama.* TO 'onitama'@'localhost';
   ```
5. Αντιγράψτε το αρχείο ρυθμίσεων και βάλτε στο αντίγραφο τον κωδικό σας στο `$DB_PASS`:
   ```
   cp private/db_upass.example.php private/db_upass.php
   ```

6. Δημιουργήστε τους πίνακες (όσα παιχνίδια υπάρχουν ήδη διαγράφονται):
   ```
   mariadb -u onitama -p onitama < sql/onitama.sql
   ```

Το API βρίσκεται στο `http://localhost/onitama/api.php/v1`.

## Δοκιμή με curl

Σε Windows PowerShell γράψτε `curl.exe` αντί για `curl` και `\"` αντί για `"` μέσα στο JSON.

| Command | Return value |
|---|---|
| `curl -i -X POST -d '{"username":"Nikos","color":"R"}' http://localhost/onitama/api.php/v1/games` | 201, `game_id`, `color`, `token` |
| `curl -i http://localhost/onitama/api.php/v1/games/1` | 200, the state of the game; 404 if it does not exist |
| `curl -i -X PUT -d '{"username":"Maria"}' http://localhost/onitama/api.php/v1/games/1/players/B` | 200, `game_id`, `color`, `token`; 409 if the seat is taken |
| `curl -i http://localhost/onitama/api.php/v1/games` | 200, the list of games |
| `curl -i -X POST -H "App-Token: TOKEN" -d '{"card":"Tiger","x":1,"y":1,"x2":1,"y2":3}' http://localhost/onitama/api.php/v1/games/1/moves` | 200, the new state of the game and `captured` (`null`, `"S"` or `"M"`). The card must be in your hand and the move must be one of its moves; 400 if not |
| `curl -i -X DELETE http://localhost/onitama/api.php/v1/games` | 405, `Allow: GET, POST` |
| `curl -i http://localhost/onitama/api.php/v1/board` | 404 |
| `curl -i -X POST -d '{bad' http://localhost/onitama/api.php/v1/games` | 400 |

## Κωδικοί κατάστασης

Όλες οι απαντήσεις είναι JSON. Το μήνυμα στα σφάλματα είναι στο πεδίο `errormesg`:

```json
{
    "errormesg": "Method DELETE is not allowed here. Use GET or POST."
}
```

| Status Code | When |
|---|---|
| 200 OK | The request succeeded |
| 201 Created | The game was created. `Location` has its address |
| 400 Bad Request | Request body is not valid JSON, a field is missing or wrong, or the move is not allowed |
| 401 Unauthorized | The `App-Token` header is missing or does not belong to a player of this game |
| 404 Not Found | No such path or game |
| 405 Method Not Allowed | The path exists but not with this method. `Allow` lists the methods allowed |
| 409 Conflict | The seat is already taken, the game has not started or has ended, or it is not your turn |
| 500 Internal Server Error | Database error |
