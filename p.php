<?php
$conn = new mysqli('localhost', 'u3478885_default', '0HTcy59L5Qd2bvmM', 'u3478885_default');
$conn->set_charset("utf8mb4");

// Очистить таблицу
$conn->query("TRUNCATE TABLE pixel_battle");

// Заполняем 100x100 = 10000 пикселей
for ($x = 0; $x < 100; $x++) {
    for ($y = 0; $y < 100; $y++) {
        $stmt = $conn->prepare("INSERT INTO pixel_battle (x, y, color) VALUES (?, ?, '#FFFFFF')");
        $stmt->bind_param("ii", $x, $y);
        $stmt->execute();
        $stmt->close();
    }
    echo "Заполнена строка $x из 99<br>";
}

echo "Готово! 10000 пикселей добавлено.";
?>