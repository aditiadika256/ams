# Audit Assessment Tool - Question Bank

> **Status:** Aktif lokal dengan gap browser contract
>
> **Tanggal audit:** 2 Januari 2027
>
> **Rujukan:** [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa child Admin **Question Bank** pada **Assessment Tool**, termasuk bank soal, wizard, review, bulk action, branch scope, dan access Student/Mentor.

## Route Backend

- `GET|HEAD /api/v1/assessment/question-banks`
- `POST /api/v1/assessment/question-banks`
- `PUT /api/v1/assessment/question-banks/{id}`
- `DELETE /api/v1/assessment/question-banks/{id}`
- `POST /api/v1/assessment/question-banks/{id}/restore`
- `GET|HEAD /api/v1/assessment/questions`
- `POST /api/v1/assessment/questions`
- `GET|HEAD /api/v1/assessment/questions/{id}`
- `PUT|PATCH /api/v1/assessment/questions/{id}`
- `DELETE /api/v1/assessment/questions/{id}`
- `POST /api/v1/assessment/questions/{id}/submit-review`
- `POST /api/v1/assessment/questions/{id}/approve`
- `POST /api/v1/assessment/questions/{id}/reject`
- `POST /api/v1/assessment/questions/bulk-review`

## Matriks Aksi

| Aksi | UI | API | Status |
| --- | --- | --- | --- |
| Cari/filter soal | Tersedia | `GET /assessment/questions` | Sebagian; Learning Topic dan Tag perlu backend support |
| Tambah Question Wizard | Tersedia | `POST /assessment/questions` | Berjalan bila bank/context sama cabang |
| Edit wizard | Tersedia | `PUT/PATCH /assessment/questions/{id}` | Berjalan |
| Lihat detail/simulasi | Tersedia | `GET /assessment/questions/{id}` | Berjalan; answer key disembunyikan dari list/detail |
| Hapus soal | Tersedia | `DELETE /assessment/questions/{id}` | Berjalan |
| Submit review | Tersedia | `POST /{id}/submit-review` | Permission perlu dicocokkan dengan lifecycle |
| Approve/reject soal | Tersedia | Approve/reject routes | Berjalan |
| Review massal | Tersedia | `POST /bulk-review` | Berjalan |
| Reward poin mentor | Tersedia | Approve/bulk payload | Perlu test reward side effect |
| Kelola bank | Tersedia | Question Bank routes | Berjalan |
| Arsip bank | Tersedia | `DELETE /question-banks/{id}` | Berjalan; ditolak bila dipakai blueprint aktif |
| Restore bank | Tersedia | `POST /question-banks/{id}/restore` | Berjalan |

## Temuan

### 1. Filter Learning Topic dan Tag belum sinkron

**Lokasi**

- `apps/web/src/components/admin/views/AssessmentQuestions/view.tsx`
- `apps/api/app/Domain/CBT/QuestionController.php`

**Masalah**

UI mengirim `learning_topic_id` dan `tag_id`, tetapi controller question list hanya memproses bank, search, context, difficulty, type, dan status.

**Perbaikan terkecil**

Tambah validator/query untuk kedua filter atau hapus kontrol yang tidak bekerja.

**Dampak jika dilewati**

Question hasil filter dapat tidak berubah meskipun UI aktif.

### 2. Lifecycle review perlu permission yang tepat

**Lokasi**

- Route: `submit-review`, `approve`, `reject`, `bulk-review`
- Controller: `QuestionController`

**Masalah**

Route submit-review memakai permission review, tetapi pembuat soal seharusnya dapat submit tanpa hak approve. Halaman UI masih menggabungkan submit dan keputusan review.

**Perbaikan terkecil**

Pisahkan permission create/update untuk submit dari permission review untuk approve/reject/bulk.

**Dampak jika dilewati**

Author boleh kehilangan tombol submit atau reviewer dapat melewati separation of duties.

### 3. Answer key tidak bocor ke response read

**Lokasi**

- `apps/api/app/Domain/CBT/QuestionController.php`
- `apps/api/tests/Feature/AssessmentBranchIsolationTest.php`

**Bukti**

Test memastikan answer key tidak ada pada list/detail untuk reader.

**Syarat tetap**

Answer key hanya boleh tersedia pada konteks attempt yang sah dan tidak boleh tampil pada Admin read biasa tanpa need.

### 4. Branch isolation kuat pada object assessment

**Lokasi**

- `AssessmentBranchIsolationTest`
- Controller Question/Context/Bank/Blueprint

**Bukti**

Bank, context, question, dan blueprint lintas cabang ditolak/difilter.

**Tersisa**

Lifecycle full attempt dari Student dan browser smoke belum diverifikasi.

### 5. Question Bank archive mempertahankan soal

**Lokasi**

- `apps/api/app/Domain/CBT/QuestionBankController.php`

**Bukti**

Bank tidak dihapus fisik, archive ditolak jika dipakai blueprint aktif, archived bank tidak dapat dipakai baru, dan restore tersedia.

**Risiko**

Soal yang sudah digunakan pada attempt historis tetap harus dipertahankan; test blueprint/attempt sudah mencakup preservasi lama.

## Dampak per role

### Member

- Tidak boleh mengakses Question Bank Admin.
- Tidak boleh membaca answer key atau membuat attempt tanpa entitlement.

### Student

- Menggunakan soal hanya lewat blueprint, exam, attempt, dan entitlement yang sah.
- Tidak boleh mengakses draft/revision/answer key Admin.

### Mentor

- Mentor dapat menjadi author/reviewer bila permission diberikan.
- Role mentor tidak otomatis memberi permission review.
- Reward poin perlu memiliki test audit dan tidak boleh dihitung dua kali.

### Admin

- Hanya user berizin yang dapat create/update/delete/review.
- Author tidak boleh menyetel sendiri status approved/revision melalui update direct.

## Urutan pekerjaan

1. Sinkronkan filter Learning Topic dan Tag.
2. Pisahkan submit-review dari approve/reject permission.
3. Tambah test reward approval dan bulk approval.
4. Tambah browser smoke wizard/create/edit/delete/archive/restore.
5. Uji review author/reviewer melalui role Member/Student/Mentor/Admin.
6. Verifikasi answer key pada Student attempt.
7. Jalankan PostgreSQL dan responsive smoke.

## Bukti verifikasi

- `AssessmentAuthorizationTest`: 7 test lulus.
- `AssessmentBlueprintTest`: 15 test lulus.
- `AssessmentBranchIsolationTest`: 7 test lulus.
- Answer key tidak tampil pada list/detail.
- Bank archive/protection/restore lulus test.
