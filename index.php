<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Peserta Bebras Challenge 2025</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<h1>Daftar Peserta Bebras Challenge 2025</h1>

<div class="school-list">
    <?php
    // Baca file JSON
    $json_file = 'data_sekolah.json';
    $json_data = file_get_contents($json_file);
    if ($json_data === false) {
        die("Error: Tidak dapat membaca file $json_file.");
    }
    $data = json_decode($json_data, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        die("Error: Format JSON tidak valid di $json_file. " . json_last_error_msg());
    }

    // Kelompokkan data berdasarkan sekolah (untuk menampilkan daftar pendamping)
    // TIDAK menyertakan kode verifikasi di output untuk keamanan
    $grouped_data = [];
    foreach ($data as $item) {
        $school_name = $item['sekolah'];
        if (!isset($grouped_data[$school_name])) {
            $grouped_data[$school_name] = [
                'pdf_file' => $item['pdf_file'], // Ambil PDF file dari entri pertama
                'pendamping_list' => []
            ];
        }
        // Gabungkan semua pendamping TANPA kode verifikasi
        foreach ($item['pendamping'] as $idx => $pendamping_nama) {
            $grouped_data[$school_name]['pendamping_list'][] = [
                'name' => $pendamping_nama
                // Kode verifikasi TIDAK dikirim ke client untuk keamanan
            ];
        }
    }

    // Urutkan daftar sekolah
    ksort($grouped_data);

    foreach ($grouped_data as $school_name => $school_info) {
        $sekolah_nama = htmlspecialchars($school_name);
        $pdf_file = $school_info['pdf_file'];
        $pendamping_list = $school_info['pendamping_list'];

        echo "<div class='school-item'>";
        echo "<h3>$sekolah_nama</h3>";
        echo "<ul class='pendamping-list'>";

        foreach ($pendamping_list as $pendamping) {
            $pendamping_nama = htmlspecialchars($pendamping['name']);
            $pdf_file_escaped = htmlspecialchars($pdf_file);
            $pendamping_nama_escaped = htmlspecialchars($pendamping_nama, ENT_QUOTES, 'UTF-8');

            // TIDAK mengirim kode verifikasi ke client untuk keamanan
            echo "<li>";
            echo "<strong>Pendamping:</strong> $pendamping_nama ";
            echo "<button class='download-btn' onclick='openModal(\"$pdf_file_escaped\", \"$pendamping_nama_escaped\")'>Download PDF</button>";
            echo "</li>";
        }

        echo "</ul>";
        echo "</div>";
    }
    ?>
</div>

<!-- The Modal -->
<div id="myModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3>Verifikasi Unduhan</h3>
        <p id="modal-pendamping-name"></p>
        <p>Masukkan 4 digit terakhir nomor telepon pendamping untuk mengunduh PDF.</p>
        <form id="verificationForm">
            <input type="hidden" id="pdfFileInput" name="pdf_file">
            <input type="hidden" id="pendampingNameInput" name="pendamping_name">
            <label for="verificationCode">Kode Verifikasi (4 Digit):</label>
            <input type="text" id="verificationCode" name="code_input" placeholder="XXXX" maxlength="4" required>
            <div id="errorMessage" class="error-message"></div>
            <button type="submit" id="submitBtn">Verifikasi dan Unduh</button>
        </form>
    </div>
</div>

<script>
    const modal = document.getElementById("myModal");

    function openModal(pdfFile, pendampingName) {
        document.getElementById("pdfFileInput").value = pdfFile;
        document.getElementById("pendampingNameInput").value = pendampingName;
        document.getElementById("modal-pendamping-name").textContent = "Pendamping: " + pendampingName;
        document.getElementById("verificationCode").value = ""; // Kosongkan input user
        document.getElementById("errorMessage").textContent = ""; // Kosongkan error
        modal.style.display = "block";
    }

    function closeModal() {
        modal.style.display = "none";
    }

    // When the user clicks anywhere outside of the modal, close it
    window.onclick = function(event) {
        if (event.target == modal) {
            closeModal();
        }
    }

    // Handle form submission dengan SERVER-SIDE VERIFICATION untuk keamanan
    document.getElementById("verificationForm").addEventListener("submit", function(event) {
        event.preventDefault(); // Prevent default form submission

        const input_code = document.getElementById("verificationCode").value.trim();
        const errorMessageDiv = document.getElementById("errorMessage");
        const pdfFileToDownload = document.getElementById("pdfFileInput").value;
        const pendampingName = document.getElementById("pendampingNameInput").value;
        const submitBtn = document.getElementById("submitBtn");

        // Clear previous error
        errorMessageDiv.textContent = "";

        // Validasi format di client-side (hanya untuk UX, validasi sebenarnya di server)
        if (input_code.length !== 4 || isNaN(input_code)) {
            errorMessageDiv.textContent = "Kode harus berupa 4 digit angka.";
            return;
        }

        // Disable button untuk mencegah double submission
        submitBtn.disabled = true;
        submitBtn.textContent = "Memverifikasi...";

        // Kirim request ke server untuk verifikasi
        const formData = new FormData();
        formData.append('pdf_file', pdfFileToDownload);
        formData.append('pendamping_name', pendampingName);
        formData.append('verification_code', input_code);

        fetch('download.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Jika verifikasi berhasil, download file menggunakan token yang diberikan
                const downloadUrl = data.download_url;
                const filename = data.filename;

                // Buat link download dan trigger
                const downloadLink = document.createElement('a');
                downloadLink.href = downloadUrl;
                downloadLink.download = filename;
                downloadLink.style.display = 'none';
                
                document.body.appendChild(downloadLink);
                downloadLink.click();
                document.body.removeChild(downloadLink);

                // Tutup modal setelah download dimulai
                closeModal();
            } else {
                // Tampilkan error dari server
                errorMessageDiv.textContent = data.error || 'Kode verifikasi salah.';
            }
        })
        .catch(error => {
            console.error('Error:', error);
            errorMessageDiv.textContent = 'Terjadi kesalahan. Silakan coba lagi nanti.';
        })
        .finally(() => {
            // Re-enable button
            submitBtn.disabled = false;
            submitBtn.textContent = "Verifikasi dan Unduh";
        });

    });
</script>

</body>
</html>