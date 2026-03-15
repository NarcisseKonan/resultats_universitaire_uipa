<?php
require_once __DIR__ . '/config/db.php';

$email    = 'admin@uipa.ci';
$password = 'Admin2025';
$hash     = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

$pdo = getDB();

// Les requètes de préparation qui corrige les injections sql
$pdo->prepare("DELETE FROM admins WHERE email = ?")->execute([$email]);

$pdo->prepare("
    INSERT INTO admins (nom, prenom, email, mot_de_passe, role)
    VALUES ('Admin', 'UIPA', ?, ?, 'super_admin')
")->execute([$email, $hash]);

echo " Admin créé avec succès !<br>";
echo "Email : <strong>" . htmlspecialchars($email) . "</strong><br>";
echo "Mot de passe : <strong>" . htmlspecialchars($password) . "</strong><br>";
echo "<br><strong style='color:red'> Supprimez ce fichier immédiatement après utilisation !</strong>";