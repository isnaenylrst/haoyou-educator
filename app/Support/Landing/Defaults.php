<?php

namespace App\Support\Landing;

/**
 * Nilai bawaan = isi landing page sebelum fitur ini ada.
 * Dipakai selama admin belum mengubah section tersebut (atau setelah "Kembalikan ke bawaan").
 * Path foto/video relatif terhadap folder public/.
 */
class Defaults
{
    public static function all(): array
    {
        return [
            'hero' => [
                'tag' => '🎮 Game Based Learning · Chinese Course',
                'title' => 'Sudah les Mandarin lama, tapi masih nggak berani ngomong Mandarin?',
                'highlight' => 'nggak berani',
                'lead' => 'Kami memperluas wawasan melalui pembelajaran bahasa Mandarin yang menyenangkan, diperkaya dengan permainan interaktif, pertukaran budaya, dan pengalaman edukatif yang membuat murid lebih aktif berbicara bahasa Mandarin.',
                'quote' => 'Belajar Mandarin itu bukan soal hafalan, tapi kebiasaan.',
                'btn_trial' => 'Daftar Trial Gratis',
                'btn_konsul' => 'Konsultasi Gratis',
                'photo' => 'assets/img/landing.jpeg',
                'video' => 'assets/vidio/haoyou.mp4',
                'chips' => [
                    ['icon' => '你好!', 'text' => 'Berani ngomong'],
                    ['icon' => '🗣️', 'text' => 'Langsung praktek ngomong'],
                    ['icon' => '🀄', 'text' => 'Full Mandarin di kelas'],
                    ['icon' => '⭐', 'text' => 'Belajar sambil main'],
                    ['icon' => '🎓', 'text' => '1k++ siswa sudah bergabung'],
                ],
                'strip' => [
                    ['icon' => '🎲', 'title' => 'Permainan interaktif', 'text' => 'Belajar lewat game, bukan sekadar menghafal.'],
                    ['icon' => '🏮', 'title' => 'Pertukaran budaya', 'text' => 'Mengenal budaya Tiongkok langsung dalam kelas.'],
                    ['icon' => '💬', 'title' => 'Aktif berbicara', 'text' => 'Murid terbiasa ngomong Mandarin setiap hari.'],
                    ['icon' => '🏫', 'title' => 'Kelas belajar', 'text' => 'Tersedia kelas offline dan online, pilih sesuai kebutuhanmu.'],
                ],
            ],

            'program' => [
                'pill' => 'Kurikulum',
                'title' => 'Program Kursus',
                'subtitle' => 'Metode belajar yang dirancang supaya anak berani & terbiasa berbicara Mandarin.',
                'masalah_pill' => 'Masalah yang sering terjadi',
                'masalah_title' => 'Apakah Anda mengalami masalah seperti ini?',
                'masalah' => [
                    'Anak ngerti, tapi nggak berani ngomong Mandarin.',
                    'Sudah ikut les Mandarin, tapi cepat lupa.',
                    'Belajar Mandarin terasa susah dan membosankan.',
                    'Tidak ada kebiasaan ngomong Mandarin di rumah.',
                    'Bingung mau mulai belajar Mandarin darimana.',
                ],
                'masalah_quote' => '“Masalahnya bukan di anaknya, tapi di metode belajarnya.”',
                'solusi_pill' => 'Solusinya',
                'solusi_title' => 'Kelas Haoyou:',
                'solusi' => [
                    'Kelas kecil (maks. 6 murid).',
                    'Guru & murid pakai Bahasa Mandarin di dalam kelas (interaktif di dalam kelas).',
                    'Fokus listening, speaking, writing, reading & kebiasaan sehari-hari.',
                    'Reward system yang memotivasi anak aktif berbicara Mandarin.',
                    'Program seru penerapan Bahasa Mandarin.',
                ],
                'umur_pill' => 'Sesuai usia',
                'umur_title' => 'Pilihan Kelompok Umur',
                'umur' => [
                    ['nama' => 'Maochong', 'usia' => '3–6 Tahun', 'foto' => 'assets/img/maochong.jpeg'],
                    ['nama' => 'Jianer', 'usia' => '7–9 Tahun', 'foto' => 'assets/img/jianer.jpeg'],
                    ['nama' => 'Hudie', 'usia' => '10–15 Tahun', 'foto' => 'assets/img/hudie.jpeg'],
                    ['nama' => 'Feixiang', 'usia' => '15++ Tahun', 'foto' => 'assets/img/feixiang.jpeg'],
                ],
            ],

            'kelas' => [
                'pill' => 'Pilih sesuai kebutuhan',
                'title' => 'Pilihan Kelas',
                'hint' => '👆 Klik salah satu kelas untuk melihat penjelasannya',
                'classes' => [
                    // ---------- DAILY ----------
                    [
                        'label' => 'Daily Activity Class',
                        'judul' => 'Regular Class — Daily Activity',
                        'img' => '',
                        'video' => 'assets/vidio/kelas-daily.mp4',
                        'intro' => "Program pembelajaran Bahasa Mandarin dengan kurikulum Haoyou dirancang untuk kelompok kecil **(2–6 peserta per kelas)** agar proses belajar lebih efektif dan interaktif.\n\nMetode pembelajaran menggunakan pendekatan **kinesthetic, sensory, dan motoric learning** yang disesuaikan dengan usia dan kebutuhan peserta. Setiap sesi dilengkapi aktivitas kreatif dan interaktif untuk meningkatkan partisipasi aktif serta membangun kepercayaan diri dalam berbahasa Mandarin.",
                        'sections' => [
                            [
                                'title' => 'Daily Activity Mandarin',
                                'img' => 'assets/img/kelas-daily-2.jpeg',
                                'text' => "Fokus pada **percakapan sehari-hari** dan penggunaan bahasa Mandarin dalam situasi praktis.\n\nPembagian fokus sesi:",
                                'list' => [
                                    '**Session 1:** Reading & Writing (pengenalan dan penulisan hanzi)',
                                    '**Session 2:** Listening & Speaking (latihan pemahaman dan komunikasi aktif)',
                                ],
                                'text2' => '',
                                'cards' => [],
                                'cols1' => false,
                                'note' => 'Kelas dilaksanakan **2 kali seminggu** dengan durasi **90 menit per sesi**.',
                            ],
                            [
                                'title' => 'Regular — Kelompok Umur',
                                'img' => 'assets/img/kelompok-umur.png',
                                'text' => '', 'list' => [], 'text2' => '', 'note' => '', 'cols1' => false,
                                'cards' => [
                                    ['t' => '🐛 Maochong (3–6 Tahun)', 'p' => 'Program bahasa Mandarin yang inovatif dan terstruktur dari Haoyou Educator, menggunakan metode pembelajaran berbasis permainan untuk anak usia 3-6 tahun.'],
                                    ['t' => '🍃 Jianer (7–9 Tahun)', 'p' => 'Program bahasa Mandarin yang inovatif dan terstruktur dari Haoyou Educator, menggunakan metode pembelajaran berbasis permainan untuk anak 7–9 tahun.'],
                                    ['t' => '🦋 Hudie (10–15 Tahun)', 'p' => 'Program bahasa Mandarin yang inovatif dan terstruktur dari Haoyou Educator, menggunakan metode pembelajaran berbasis permainan untuk anak 10–14 tahun.'],
                                    ['t' => '☁️ Feixiang (15++ Tahun)', 'p' => 'Kursus bahasa Mandarin baru dan inovatif untuk dewasa usia 15 tahun ke atas, dikembangkan khusus untuk melengkapi kehidupan dewasa yang penuh kesibukan dan membantu mereka mencapai tujuan belajar.'],
                                ],
                            ],
                        ],
                    ],

                    // ---------- HSK ----------
                    [
                        'label' => 'HSK Preparation',
                        'judul' => 'HSK Preparation',
                        'img' => '',
                        'video' => 'assets/vidio/kelas-hsk.mp4',
                        'intro' => 'Program **persiapan ujian HSK** di Haoyou dirancang secara terstruktur, terakselerasi, dan berorientasi hasil. Melalui kurikulum yang telah diplotting secara sistematis dan workbook interaktif eksklusif, peserta dapat mencapai target level dengan **waktu yang lebih efisien** dibandingkan program konvensional pada umumnya.',
                        'sections' => [
                            [
                                'title' => 'Structured & Accelerated Learning System', 'img' => '',
                                'text' => 'Setiap level HSK memiliki roadmap pembelajaran yang **jelas, dengan target capaian** di setiap pertemuan. Materi disampaikan secara bertahap dan terintegrasi sehingga tidak ada pengulangan yang tidak perlu atau pembahasan yang melebar dari standar ujian.',
                                'list' => [], 'text2' => '', 'cards' => [], 'cols1' => false, 'note' => '',
                            ],
                            [
                                'title' => 'Exclusive Interactive Workbook', 'img' => '',
                                'text' => 'Haoyou menyediakan workbook interaktif yang dirancang khusus sesuai standar masing-masing level HSK, yang mencakup:',
                                'list' => ['Seluruh kosakata dan hanzi **sesuai level**', '**Ilustrasi visual** untuk memperkuat pemahaman', 'Urutan penulisan (stroke order) yang **sistematis**', 'Latihan **terarah** sesuai materi setiap sesi'],
                                'text2' => '', 'cards' => [], 'cols1' => false,
                                'note' => 'Peserta tidak hanya menghafal, tetapi memahami pola dan struktur bahasa secara menyeluruh.',
                            ],
                            [
                                'title' => 'Efficient Timeframe with Clear Target', 'img' => '',
                                'text' => 'Melalui sistem pembelajaran yang terstruktur dan intensif, durasi penyelesaian level menjadi lebih jelas dan terukur. Sebagai gambaran umum:',
                                'list' => ['**HSK 1** dapat diselesaikan dalam **2 bulan**', '**HSK 2** dapat diselesaikan dalam **3 bulan**'],
                                'text2' => 'Durasi ini dirancang untuk peserta yang mengikuti program secara konsisten sesuai jadwal yang ditentukan, sehingga bisa naik level lebih cepat tanpa mengurangi kualitas pemahaman dan kesiapan menghadapi ujian resmi.',
                                'cards' => [], 'cols1' => false, 'note' => '',
                            ],
                            [
                                'title' => 'Exam Strategy & Simulation', 'img' => '',
                                'text' => 'Peserta mendapatkan **latihan soal berkala, simulasi ujian, serta strategi manajemen waktu** untuk memastikan kesiapan optimal saat mengikuti tes HSK resmi.',
                                'list' => [], 'text2' => '', 'cards' => [], 'cols1' => false,
                                'note' => 'Dengan pendekatan terintegrasi ini, Program HSK Haoyou menghadirkan pembelajaran yang lebih fokus, efisien, dan berorientasi pada hasil nyata.',
                            ],
                            [
                                'title' => 'Target Setiap Level HSK', 'img' => 'assets/img/kelas-hsk-3.png',
                                'text' => '', 'list' => [], 'text2' => '', 'note' => '', 'cols1' => true,
                                'cards' => [
                                    ['t' => 'HSK 1', 'p' => '**150 kata.** Perkenalan diri (nama, negara, usia), angka, waktu, kata tanya dasar, anggota keluarga, hobi sederhana.'],
                                    ['t' => 'HSK 2', 'p' => '**150 kata baru (total 300).** Kehidupan sehari-hari (belanja, transportasi, cuaca, pekerjaan), membahas kegiatan, membuat janji, kalimat perbandingan sederhana.'],
                                    ['t' => 'HSK 3', 'p' => '**300 kata baru (total 600).** Komunikasi dalam kehidupan, studi, dan kerja. Dapat menceritakan pengalaman, rencana, memberi saran, dan menjelaskan alasan.'],
                                    ['t' => 'HSK 4', 'p' => '**600 kata baru (total 1200).** Dapat berdiskusi tentang topik yang lebih abstrak dan luas di berbagai bidang.'],
                                    ['t' => 'HSK 5', 'p' => '**1300 kata baru (total 2500).** Dapat memahami teks panjang, menangkap maksud penulis, dan menggunakan bahasa secara efektif dalam konteks sosial dan profesional.'],
                                    ['t' => 'HSK 6', 'p' => '**2500 kata baru (total 5000+).** Setara dengan penutur asli berpendidikan dalam banyak situasi, mampu melakukan analisis dan evaluasi.'],
                                ],
                            ],
                        ],
                    ],

                    // ---------- BUSINESS ----------
                    [
                        'label' => 'Business Class',
                        'judul' => 'Business Executive Program',
                        'img' => '',
                        'video' => 'assets/vidio/kelas-business.mp4',
                        'intro' => "Business Executive Program dirancang untuk peserta yang ingin menggunakan Bahasa Mandarin secara **profesional dalam dunia kerja dan bisnis.**\n\nProgram ini tidak hanya berfokus pada kemampuan bahasa, tetapi juga pada kesiapan **menghadapi lingkungan kerja** dengan perusahaan Tiongkok atau perusahaan yang bekerja sama dengan mitra Tiongkok.",
                        'sections' => [
                            [
                                'title' => 'Professional Communication Training', 'img' => '',
                                'text' => 'Peserta akan mempelajari:',
                                'list' => ['**Business conversation & formal communication**', '**Email dan korespondensi profesional**', '**Terminologi bisnis dan industri**', '**Simulasi meeting dan negosiasi**', '**Cultural understanding** dalam lingkungan kerja Tiongkok'],
                                'text2' => '', 'cards' => [], 'cols1' => false,
                                'note' => 'Materi dirancang agar peserta mampu berkomunikasi dengan percaya diri dan tepat secara konteks profesional.',
                            ],
                            [
                                'title' => 'Interview Preparation at Every Level', 'img' => '',
                                'text' => 'Pada akhir setiap level, peserta mengikuti sesi khusus: **Executive Interview Simulation**, yang mencakup:',
                                'list' => ['Simulasi **wawancara kerja** dalam Bahasa Mandarin', '**Pertanyaan umum** yang sering digunakan perusahaan atau atasan Tiongkok', 'Latihan menjawab dengan **struktur yang profesional**', 'Koreksi **pelafalan, intonasi, dan body language**'],
                                'text2' => '', 'cards' => [], 'cols1' => false,
                                'note' => 'Peserta tidak hanya menguasai bahasa, tetapi juga memahami ekspektasi komunikasi dalam budaya kerja Tiongkok.',
                            ],
                            [
                                'title' => 'Career Support & Industry Network Access', 'img' => '',
                                'text' => "Sebagai bagian dari komitmen Haoyou terhadap pengembangan karier peserta, kami memberikan akses peluang kerja melalui perusahaan mitra yang bekerja sama dengan Haoyou.\n\nPeserta yang telah menyelesaikan level tertentu dan memenuhi standar kompetensi dapat **direkomendasikan ke perusahaan rekanan.** Melalui jalur ini, peserta memiliki peluang penerimaan yang lebih kompetitif dibandingkan jalur pendaftaran umum, karena:",
                                'list' => ['Kompetensi bahasa telah terstandarisasi', 'Peserta telah melalui evaluasi internal', 'Perusahaan memahami standar pelatihan Haoyou'],
                                'text2' => '', 'cards' => [], 'cols1' => false, 'note' => '',
                            ],
                            [
                                'title' => 'Structured & Progressive System', 'img' => '',
                                'text' => 'Program disusun bertahap dari level dasar hingga lanjutan, dengan target kemampuan yang jelas di setiap fase. Setiap level mencakup:',
                                'list' => ['Target vocabulary & business terminology', 'Practical speaking drills', 'Case study & role play', 'Final interview simulation'],
                                'text2' => '', 'cards' => [], 'cols1' => false, 'note' => '',
                            ],
                        ],
                    ],

                    // ---------- TRAVEL ----------
                    [
                        'label' => 'Traveling Class',
                        'judul' => 'Travel Mandarin Immersion Program',
                        'img' => '',
                        'video' => 'assets/vidio/kelas-travel.mp4',
                        'intro' => "Travel Mandarin Immersion Program dirancang untuk peserta yang ingin mempelajari Bahasa Mandarin secara praktis dan langsung **menggunakannya dalam situasi nyata** saat bepergian ke Tiongkok.\n\nProgram ini tidak hanya berfokus pada percakapan dasar, tetapi juga pada kesiapan komunikasi di **berbagai situasi** perjalanan internasional.",
                        'sections' => [
                            [
                                'title' => 'Practical Travel Communication Training', 'img' => '',
                                'text' => 'Peserta mempelajari percakapan yang sering digunakan dalam situasi nyata, termasuk:',
                                'list' => ['Percakapan di bandara dan imigrasi', 'Check-in hotel dan reservasi', 'Memesan makanan di restoran', 'Berbelanja dan menanyakan harga', 'Menggunakan transportasi umum', 'Bertanya arah dan lokasi', 'Situasi darurat ringan'],
                                'text2' => '', 'cards' => [], 'cols1' => false,
                                'note' => 'Materi berbasis **skenario, role-play, dan simulasi** agar peserta terbiasa merespons secara spontan dan percaya diri.',
                            ],
                            [
                                'title' => 'Real-Life Application in China', 'img' => '',
                                'text' => 'Haoyou menyelenggarakan **Travel Learning Trip ke Tiongkok (opsional)** sebagai praktik langsung dari materi yang telah dipelajari. Dalam perjalanan ini, peserta akan:',
                                'list' => ['Menggunakan Bahasa Mandarin dalam interaksi nyata', 'Berkomunikasi langsung dengan penutur asli', 'Menghadapi situasi autentik di lingkungan lokal'],
                                'text2' => '', 'cards' => [], 'cols1' => false,
                                'note' => 'Pengalaman belajar jauh lebih mendalam dibandingkan pembelajaran di kelas saja.',
                            ],
                            [
                                'title' => 'Daily Challenge Mission Book', 'img' => '',
                                'text' => 'Setiap peserta menerima **Travel Challenge Book** berisi misi harian yang harus diselesaikan selama perjalanan. Contoh misi:',
                                'list' => ['Menanyakan harga makanan kepada penjual lokal', 'Melakukan transaksi tanpa bantuan penerjemah', 'Bertanya arah kepada warga setempat', 'Melakukan pemesanan makanan secara mandiri', 'Melakukan percakapan singkat dengan penduduk lokal'],
                                'text2' => 'Setiap misi yang berhasil divalidasi oleh mentor pendamping. Peserta yang menyelesaikan seluruh tantangan mendapatkan **Certificate of Mandarin Travel Achievement** serta hadiah apresiasi setelah kembali ke Indonesia.',
                                'cards' => [], 'cols1' => false, 'note' => '',
                            ],
                            [
                                'title' => 'Confidence & Cultural Understanding', 'img' => '',
                                'text' => 'Selain bahasa, peserta juga akan memahami:',
                                'list' => ['Etika komunikasi di Tiongkok', 'Budaya antre, transaksi, dan sopan santun', 'Kebiasaan lokal yang penting diketahui wisatawan'],
                                'text2' => '', 'cards' => [], 'cols1' => false,
                                'note' => 'Peserta tidak hanya bisa berbicara, tetapi juga **beradaptasi** dengan lingkungan budaya yang berbeda.',
                            ],
                        ],
                    ],

                    // ---------- PRIVATE ----------
                    [
                        'label' => 'Private Class',
                        'judul' => 'Private Class',
                        'img' => '',
                        'video' => 'assets/vidio/private-class.mp4',
                        'intro' => 'Program Private Class dirancang secara fleksibel untuk kebutuhan individu **(1-on-1)** maupun **private group.**',
                        'sections' => [
                            [
                                'title' => 'Yang Kami Sediakan', 'img' => '', 'text' => '',
                                'list' => ['Kurikulum yang disesuaikan dengan tujuan peserta', 'Kecepatan belajar sesuai kemampuan masing-masing', 'Course outline sebelum sesi dimulai', 'Pembelajaran terarah sesuai jumlah sesi yang diambil'],
                                'text2' => '', 'cards' => [], 'cols1' => false,
                                'note' => 'Tersedia dalam format **online maupun offline** dengan durasi **90 menit** per sesi.',
                            ],
                        ],
                    ],

                    // ---------- NATIVE ----------
                    [
                        'label' => 'Native Speaker Program',
                        'judul' => 'Native Speaker Program',
                        'img' => '',
                        'video' => 'assets/vidio/native-speaker.mp4',
                        'intro' => 'Pembelajaran bersama **Native Mandarin Speaker dari China** dengan metode komunikasi langsung untuk meningkatkan **fluency** dan kepercayaan diri.',
                        'sections' => [
                            [
                                'title' => 'Materi Dapat Disesuaikan Untuk', 'img' => '', 'text' => '',
                                'list' => ['Daily Conversation', 'Academic Purpose', 'Professional / Business', 'Pronunciation & Fluency Improvement'],
                                'text2' => '', 'cards' => [], 'cols1' => false, 'note' => '',
                            ],
                        ],
                    ],
                ],
            ],

            'layanan' => [
                'pill' => 'Layanan profesional',
                'title' => 'Layanan Kami',
                'subtitle' => 'Haoyou juga menyediakan layanan profesional untuk kebutuhan personal maupun korporasi:',
                'items' => [
                    ['icon' => '🗺️', 'text' => 'Mandarin Travel Assistance'],
                    ['icon' => '🧑‍💼', 'text' => 'Professional Tour Guide (Mandarin – Indonesia – English)'],
                    ['icon' => '📝', 'text' => 'Certified Translator (Dokumen Resmi & Bisnis)'],
                    ['icon' => '💬', 'text' => 'Professional Interpreter (Meeting, Event, Negotiation)'],
                    ['icon' => '📄', 'text' => 'Mandarin Book Typing & Academic Formatting'],
                ],
                'video' => 'assets/vidio/layanan-kami.mp4',
            ],

            'reward' => [
                'pill' => 'Motivasi belajar',
                'title' => 'Reward System',
                'subtitle' => 'Semakin aktif belajar & berbicara Mandarin, semakin banyak reward yang bisa ditukar.',
                'items' => [
                    ['nama' => 'Samsung Smart TV 32 Inch', 'gambar' => 'assets/img/samsung.jpg'],
                    ['nama' => 'Nintendo Switch OLED v2', 'gambar' => 'assets/img/nintendo.jpg'],
                    ['nama' => 'PlayStation 5 Original', 'gambar' => 'assets/img/ps5.jpg'],
                    ['nama' => 'Sepeda Listrik', 'gambar' => 'assets/img/sepedah.jpg'],
                    ['nama' => 'Mobil Listrik Anak', 'gambar' => 'assets/img/mobil.jpg'],
                ],
            ],

            'event' => [
                'pill' => 'Belajar lewat pengalaman',
                'title' => 'Event',
                'intro' => 'Di Haoyou, kami percaya bahwa bahasa Mandarin tidak hanya dipelajari dari buku, tetapi juga melalui **pengalaman nyata**. Karena itu, kami secara rutin mengadakan berbagai **event edukasi interaktif** yang membantu siswa belajar Mandarin melalui aktivitas kehidupan sehari-hari.',
                'label' => '✔ Event edukasi interaktif',
                'text' => 'Dalam event ini, siswa akan menggunakan **bahasa Mandarin secara langsung** sambil melakukan kegiatan seru, seperti membuat parfum, membuat pizza, membuat steak sandwich, dll. Melalui aktivitas ini, siswa belajar kosakata baru, memahami instruksi dalam bahasa Mandarin, serta berlatih berbicara secara **natural dalam situasi nyata.**',
                'video' => 'assets/vidio/recap-event.mp4',
                'poster' => 'assets/img/event.jpeg',
                'band' => 'Selama kegiatan berlangsung, peserta akan mengikuti instruksi, berinteraksi, dan melakukan berbagai aktivitas menggunakan bahasa Mandarin yang dipandu oleh pengajar Haoyou. Pendekatan ini membantu siswa memahami **penggunaan bahasa dalam konteks nyata**, meningkatkan **kepercayaan diri** dalam berbicara, serta membuat proses pembelajaran menjadi lebih **menyenangkan dan bermakna.**',
                'closing' => [
                    'Melalui program ini, Haoyou berkomitmen menghadirkan pengalaman belajar bahasa Mandarin yang tidak hanya **efektif secara akademis**, tetapi juga relevan dengan kehidupan sehari-hari.',
                    'Dengan metode ini, proses belajar menjadi lebih menyenangkan, lebih mudah dipahami, dan lebih membekas, karena siswa tidak hanya menghafal, tetapi juga **mengalami langsung** penggunaan bahasa Mandarin dalam kehidupan sehari-hari.',
                ],
            ],

            'testimoni' => [
                'pill' => 'Bukti nyata',
                'title' => 'Kata Mereka Setelah Belajar Disini',
                'subtitle' => 'Kepuasan siswa dan orang tua menjadi motivasi kami untuk terus memberikan pengalaman belajar Mandarin yang menyenangkan dan berkualitas.',
                'photos' => array_map(fn ($f) => ['img' => 'assets/img/' . $f], [
                    'testimoni1.jpeg', 'testimoni2.jpeg', 'testimoni3.jpeg', 'testimoni4.jpeg', 'testimoni5.jpeg',
                    'testimoni6.jpeg', 'testimoni7.jpeg', 'testimoni8.jpeg', 'testimoni9.jpeg', 'testimoni10.png',
                ]),
            ],

            'biaya' => [
                'pill' => 'Biaya Kursus',
                'title' => 'Haoyou Educator',
                'subtitle' => 'Mandarin Learning Center di Malang, mengajak murid belajar Mandarin lewat Game Based Learning, event nyata, dan sistem reward yang memotivasi.',
                'price_label' => 'Harga mulai dari',
                'price' => 'Rp550rb',
                'price_unit' => '/ bulan',
                'btn' => 'Daftar Sekarang',
            ],

            'kontak' => [
                'whatsapp' => '62895352684913',
                'whatsapp_display' => '(+62) 895-3526-84913',
                'instagram' => 'haoyou.educator',
                'tiktok' => 'haoyoueducator',
                'address' => "Jl. Terusan Dieng No. 9E,\nMalang 65115",
                'copyright' => '© 2026 Haoyou Educator. Semua hak dilindungi.',
            ],
        ];
    }
}