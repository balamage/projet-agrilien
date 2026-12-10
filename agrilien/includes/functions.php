<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('error', 'Connectez-vous pour accéder à cette page.');
        redirect('connexion.php');
    }

    $statement = db()->prepare('SELECT status FROM users WHERE id = :id');
    $statement->execute(['id' => $user['id']]);
    if ($statement->fetchColumn() !== 'active') {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('error', 'Ce compte est suspendu. Contactez l’administration.');
        redirect('connexion.php');
    }

    return $user;
}

function require_role(string $role): array
{
    $user = require_login();
    if ($user['role'] !== $role) {
        http_response_code(403);
        exit('Accès refusé.');
    }

    return $user;
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return $message;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Votre session a expiré. Veuillez réessayer.');
    }
}

function whatsapp_link(string $phone, string $message = ''): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (str_starts_with($digits, '0')) {
        $digits = '243' . substr($digits, 1);
    }

    return 'https://wa.me/' . $digits . ($message === '' ? '' : '?text=' . rawurlencode($message));
}

function format_price(string|float|int $price): string
{
    return number_format((float) $price, 0, ',', ' ') . ' FC';
}

function format_quantity(string|float|int $quantity): string
{
    return rtrim(rtrim(number_format((float) $quantity, 2, ',', ' '), '0'), ',');
}

function product_icon(string $category): string
{
    return match ($category) {
        'Fruits & légumes' => '🥑',
        'Céréales & légumineuses' => '🌾',
        'Tubercules' => '🥔',
        'Élevage' => '🐐',
        'Café & cacao' => '☕',
        default => '🌱',
    };
}

function store_image_upload(array $file, string $directoryName, int $maxSize, string $sizeError): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new RuntimeException('Le transfert de la photo a échoué. Réessayez.');
    }
    if (($file['size'] ?? 0) > $maxSize) {
        throw new RuntimeException($sizeError);
    }

    $image = @getimagesize($file['tmp_name']);
    $mime = $image['mime'] ?? '';
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Choisissez une image JPG, PNG ou WebP valide.');
    }

    $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $directoryName;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Le dossier de photos ne peut pas être créé.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Impossible d’enregistrer la photo. Vérifiez les permissions du serveur.');
    }

    return 'uploads/' . $directoryName . '/' . $filename;
}

function store_product_image(array $file): ?string
{
    return store_image_upload($file, 'products', 5 * 1024 * 1024, 'La photo ne peut pas dépasser 5 Mo.');
}

function store_profile_image(array $file): ?string
{
    return store_image_upload($file, 'profiles', 2 * 1024 * 1024, 'La photo de profil ne peut pas dépasser 2 Mo.');
}

function delete_stored_image(?string $path, string $directoryName): void
{
    $pattern = '~^uploads/' . preg_quote($directoryName, '~') . '/[a-f0-9]{32}\.(jpg|png|webp)$~';
    if (!$path || !preg_match($pattern, $path)) {
        return;
    }

    $file = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (is_file($file) && !unlink($file)) {
        throw new RuntimeException('Impossible de supprimer l’image enregistrée.');
    }
}

function delete_product_image(?string $path): void
{
    delete_stored_image($path, 'products');
}

function delete_profile_image(?string $path): void
{
    delete_stored_image($path, 'profiles');
}

function create_database_backup(): string
{
    $directory = 'D:\\SauvegardesAgrilien';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Le dossier de sauvegarde sur le disque D: ne peut pas être créé.');
    }

    $backupPath = $directory . DIRECTORY_SEPARATOR . 'agrilien.sql';
    $temporaryPath = $backupPath . '.tmp.' . bin2hex(random_bytes(8));
    $file = @fopen($temporaryPath, 'xb');
    if ($file === false) {
        throw new RuntimeException('Le fichier temporaire de sauvegarde ne peut pas être créé sur le disque D:.');
    }

    $connection = db();
    $write = static function (string $contents) use ($file): void {
        $offset = 0;
        $length = strlen($contents);
        while ($offset < $length) {
            $written = fwrite($file, substr($contents, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('L’écriture de la sauvegarde a échoué. Vérifiez l’espace disponible sur le disque D:.');
            }
            $offset += $written;
        }
    };

    try {
        $connection->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $connection->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $write("-- Agrilien database backup generated on " . date(DATE_ATOM) . "\nSET NAMES utf8mb4;\nUSE `agrilien`;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        $tableRows = $connection->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        if (!$tableRows) {
            throw new RuntimeException('Aucune table n’a été trouvée dans la base de données.');
        }

        $tableNames = array_map(static fn (array $tableRow): string => (string) $tableRow[0], $tableRows);
        $knownTables = array_fill_keys($tableNames, true);
        $dependencies = array_fill_keys($tableNames, []);
        $references = $connection->query('SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($references as $reference) {
            $tableName = (string) $reference['TABLE_NAME'];
            $referencedTable = (string) $reference['REFERENCED_TABLE_NAME'];
            if (isset($knownTables[$tableName], $knownTables[$referencedTable]) && $tableName !== $referencedTable
                && !in_array($referencedTable, $dependencies[$tableName], true)) {
                $dependencies[$tableName][] = $referencedTable;
            }
        }

        $remainingTables = $knownTables;
        $orderedTables = [];
        while ($remainingTables) {
            $addedTable = false;
            foreach (array_keys($remainingTables) as $tableName) {
                $dependenciesCreated = true;
                foreach ($dependencies[$tableName] as $referencedTable) {
                    if (!in_array($referencedTable, $orderedTables, true)) {
                        $dependenciesCreated = false;
                        break;
                    }
                }
                if ($dependenciesCreated) {
                    $orderedTables[] = $tableName;
                    unset($remainingTables[$tableName]);
                    $addedTable = true;
                }
            }
            if (!$addedTable) {
                throw new RuntimeException('L’ordre de création des tables liées ne peut pas être déterminé.');
            }
        }

        $createStatements = [];
        foreach ($orderedTables as $tableName) {
            $quotedTable = '`' . str_replace('`', '``', $tableName) . '`';
            $createRow = $connection->query('SHOW CREATE TABLE ' . $quotedTable)->fetch(PDO::FETCH_NUM);
            $createSql = $createRow[1] ?? null;
            if (!is_string($createSql)) {
                throw new RuntimeException('La structure de la table ' . $tableName . ' ne peut pas être sauvegardée.');
            }
            $createStatements[$tableName] = $createSql;
        }

        foreach (array_reverse($orderedTables) as $tableName) {
            $quotedTable = '`' . str_replace('`', '``', $tableName) . '`';
            $write('DROP TABLE IF EXISTS ' . $quotedTable . ";\n");
        }
        $write("\n");
        foreach ($orderedTables as $tableName) {
            $write($createStatements[$tableName] . ";\n\n");
        }

        foreach ($orderedTables as $tableName) {
            $quotedTable = '`' . str_replace('`', '``', $tableName) . '`';
            $rows = $connection->query('SELECT * FROM ' . $quotedTable);
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                $quotedColumns = [];
                $quotedValues = [];
                foreach ($row as $columnName => $value) {
                    $quotedColumns[] = '`' . str_replace('`', '``', (string) $columnName) . '`';
                    if ($value === null) {
                        $quotedValues[] = 'NULL';
                    } else {
                        $quotedValue = $connection->quote((string) $value, PDO::PARAM_STR);
                        if ($quotedValue === false) {
                            throw new RuntimeException('Une valeur de la table ' . $tableName . ' ne peut pas être sauvegardée.');
                        }
                        $quotedValues[] = $quotedValue;
                    }
                }
                $write('INSERT INTO ' . $quotedTable . ' (' . implode(', ', $quotedColumns) . ') VALUES (' . implode(', ', $quotedValues) . ");\n");
            }
            $rows->closeCursor();
            $write("\n");
        }

        $write("SET FOREIGN_KEY_CHECKS=1;\n");
        $connection->commit();
        if (!fclose($file)) {
            $file = null;
            throw new RuntimeException('La sauvegarde temporaire n’a pas pu être finalisée.');
        }
        $file = null;
        if (!rename($temporaryPath, $backupPath)) {
            throw new RuntimeException('La sauvegarde terminée ne peut pas remplacer le fichier existant sur le disque D:.');
        }
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        if (is_resource($file)) {
            fclose($file);
        }
        if (is_file($temporaryPath)) {
            @unlink($temporaryPath);
        }
        throw $exception;
    }

    return $backupPath;
}

function create_notification(int $userId, string $type, string $title, string $message, string $link): void
{
    $statement = db()->prepare('INSERT INTO notifications (user_id, type, title, message, link) VALUES (:user_id, :type, :title, :message, :link)');
    $statement->execute([
        'user_id' => $userId,
        'type' => $type,
        'title' => $title,
        'message' => $message,
        'link' => $link,
    ]);
}

function product_count(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM products p JOIN users u ON u.id = p.user_id WHERE p.status = 'published' AND u.status = 'active' AND p.quantity > 0")->fetchColumn();
}

function order_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'En attente',
        'accepted' => 'Acceptée',
        'rejected' => 'Refusée',
        'completed' => 'Terminée',
        'cancelled' => 'Annulée',
        default => 'Inconnue',
    };
}

function product_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'En attente',
        'published' => 'Publié',
        'paused' => 'En pause',
        'rejected' => 'Refusé',
        default => 'Inconnu',
    };
}
