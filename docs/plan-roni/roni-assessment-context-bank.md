# Audit Assessment Tool - Context Bank

> **Status:** Sebagian berfungsi lokal
>
> **Tanggal audit:** 2 Januari 2027
>
> **Rujukan:** [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa child Admin **Context Bank** pada **Assessment Tool** dari UI sampai API dan konteks CBT untuk Member, Student, dan Mentor.

## Route Backend

- `GET|HEAD /api/v1/assessment/contexts`
- `POST /api/v1/assessment/contexts`
- `GET|HEAD /api/v1/assessment/contexts/{context}`
- `PUT|PATCH /api/v1/assessment/contexts/{context}`
- `DELETE /api/v1/assessment/contexts/{context}`

Permission:

- Read/view: `assessment-context.view` atau permission create/update/delete yang juga menerima read.
- Create: `assessment-context.create`.
- Update: `assessment-context.update`.
- Delete: `assessment-context.delete`.
- Fallback: `manage_learning_content`.

## Matriks Aksi

| Aksi | UI | API | Status |
| --- | --- | --- | --- |
| Cari | Tersedia | `GET ...?search=` | Berjalan |
| Filter media | Tersedia | `media_type` | Sebagian; UI mengirim `text` tetapi backend hanya menerima image/audio/video |
| Filter topic | Tersedia | `topic_id` | Tidak diproses controller |
| Filter linked/unlinked | Tersedia | `relation` | Tidak diproses controller |
| Pagination | Tersedia | `page`, `per_page` | Sebagian berjalan |
| Lihat detail | Tersedia | `GET /contexts/{id}` | Berjalan |
| Tambah context | Tersedia | `POST /contexts` | Sebagian; field topic/content_format tidak tersimpan |
| Edit context | Tersedia | `PUT/PATCH /contexts/{id}` | Sebagian |
| Hapus | Tersedia | `DELETE /contexts/{id}` | Berjalan sebagai row_status -1 |
| Tambah Question dari context | Tersedia | Tab handoff ke Question Bank | UI tersedia; payload wizard perlu diuji browser |
| Kelola topik context | Tersedia | UI memanggil taxonomy/assessment endpoint | Belum diverifikasi end-to-end |

## Temuan

### 1. Payload context tidak sinkron dengan backend

**Lokasi**

- `apps/web/src/components/admin/views/AssessmentContexts/view.tsx`
- `apps/api/app/Domain/CBT/AssessmentContextController.php`

**Masalah**

Frontend mengirim `topic_id`, `content_format`, dan kadang `media_type=text`. Controller hanya menyimpan `title`, `body_content`, `media_url`, dan `media_type` dengan enum image/audio/video.

**Perbaikan terkecil**

Pilih satu contract:

- Backend menerima dan menyimpan `topic_id/content_format`; atau
- UI hanya memakai field yang benar-benar didukung.

Untuk media type text, backend perlu menerima `text` atau UI menghilangkan pilihan tersebut.

**Dampak jika dilewati**

Data topic dan format dapat hilang atau request edit/create mendapat HTTP 422.

### 2. Filter topic, relation, dan statistik belum sinkron

**Lokasi**

- UI filter/pagination Context Bank.
- Controller `index()`.

**Masalah**

UI membaca `stats`, tetapi controller saat ini tidak mengembalikan `stats`.

UI mengirim `topic_id` dan `relation`, tetapi controller tidak memproses keduanya.

**Perbaikan terkecil**

Tambah validasi/query dan response `stats/meta` yang konsisten.

**Dampak jika dilewati**

Ringkasan dan filter tampak aktif tetapi dataset tidak berubah.

### 3. Branch isolation sudah dilindungi

**Lokasi**

- `apps/api/tests/Feature/AssessmentBranchIsolationTest.php`

**Bukti**

Test menolak context, bank, question, dan blueprint lintas cabang.

**Tersisa**

Browser smoke dan deployment PostgreSQL belum dijalankan.

## Dampak per role

### Member

- Tidak boleh menggunakan Context Bank Admin.
- Context hanya boleh muncul pada attempt yang dibuka lewat entitlement Program.

### Student

- Tidak boleh mengelola context.
- Hanya boleh membaca context yang sudah melewati enrollment, program access, dan attempt authorization.

### Mentor

- Mentor harian/utama hanya dapat mengelola context bila memiliki permission assessment-context.
- Ketersediaan role bukan pengganti permission atau branch scope.

### Admin

- Create/update/delete memakai permission terpisah.
- Branch owner dibatasi cabang; global role tetap dapat lintas cabang sesuai keputusan backlog.

## Urutan pekerjaan

1. Tambah test payload text/topic/content_format.
2. Sinkronkan validator backend dan payload UI.
3. Implementasikan filter topic/relation dan response stats.
4. Tambah browser smoke list/detail/create/edit/delete.
5. Uji lintas branch dan role.
6. Jalankan PostgreSQL serta responsive smoke.

## Bukti verifikasi

- `AssessmentAuthorizationTest`: 7 test lulus.
- `AssessmentBranchIsolationTest`: 7 test lulus.
- `AssessmentBlueprintTest`: 15 test lulus.
- Route Context Bank terdaftar dengan permission terpisah.
