CREATE TABLE users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('client','operator') NOT NULL DEFAULT 'client'
) ENGINE=InnoDB;
CREATE TABLE bonus_accounts (
 user_id INT UNSIGNED PRIMARY KEY,
 balance BIGINT UNSIGNED NOT NULL DEFAULT 0,
 saved_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE purchases (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 account_id INT UNSIGNED NOT NULL,
 operator_id INT UNSIGNED NOT NULL,
 receipt VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 gross_cents INT UNSIGNED NOT NULL CHECK(gross_cents BETWEEN 1 AND 100000000),
 redeemed INT UNSIGNED NOT NULL,
 earned INT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX (account_id,id),
 FOREIGN KEY (account_id) REFERENCES bonus_accounts(user_id),
 FOREIGN KEY (operator_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE bonus_transactions (
 purchase_id INT UNSIGNED NOT NULL,
 kind ENUM('redeem','earn') NOT NULL,
 points INT UNSIGNED NOT NULL CHECK(points > 0),
 PRIMARY KEY (purchase_id,kind),
 FOREIGN KEY (purchase_id) REFERENCES purchases(id)
) ENGINE=InnoDB;
