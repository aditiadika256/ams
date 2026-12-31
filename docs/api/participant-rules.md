# Participant Rules API

Roster grup dikelola per `ProgramBatch`. Endpoint ini tidak memberikan akses belajar; `ProgramAccess` tetap menjadi sumber entitlement.

## Authentication and permissions

Semua endpoint memerlukan bearer token Sanctum.

- `GET` roster: `component-participant.manage`, `component-definition.view`, atau `manage_global_settings`.
- Mutasi: `component-participant.manage` atau `manage_global_settings`.

Base path: `/api/v1/admin/programs/{program}/batches/{batch}/participants`

## Endpoints

| Method | Path | Keterangan |
|---|---|---|
| `GET` | `/` | Aturan, grup, roster grup, dan akses aktif yang belum ditempatkan. |
| `PUT` | `/rule` | Simpan batas maksimum anggota per grup. |
| `POST` | `/groups` | Buat grup; aturan ukuran harus sudah tersimpan. |
| `PUT` | `/groups/{groupId}` | Ubah nama grup. |
| `DELETE` | `/groups/{groupId}` | Hapus grup kosong. |
| `POST` | `/groups/{groupId}/members` | Tempatkan `ProgramAccess` aktif ke grup. |
| `DELETE` | `/groups/{groupId}/members/{programAccess}` | Keluarkan akses dari grup. |
| `PUT` | `/groups/{groupId}/leader` | Tetapkan atau hapus ketua grup. |

### Simpan aturan

`PUT /api/v1/admin/programs/24/batches/7/participants/rule`

```json
{ "max_group_size": 8 }
```

`max_group_size` wajib bernilai 1–1000 dan tidak boleh melampaui kapasitas batch bila batch memiliki kapasitas. Nilai baru tidak boleh lebih kecil dari jumlah anggota grup yang sudah ada.

### Buat grup dan tempatkan peserta

```http
POST /api/v1/admin/programs/24/batches/7/participants/groups
Content-Type: application/json
```

```json
{ "name": "Kelompok A" }
```

```http
POST /api/v1/admin/programs/24/batches/7/participants/groups/12/members
Content-Type: application/json
```

```json
{ "program_access_id": 108 }
```

Peserta harus memiliki `ProgramAccess` aktif, belum diarsipkan, dan langsung terkait ke batch pada URL. Satu `ProgramAccess` hanya dapat berada di satu grup. Role `student` atau `mentor` tidak digunakan untuk menentukan kelayakan.

### Set ketua

`PUT /api/v1/admin/programs/24/batches/7/participants/groups/12/leader`

```json
{ "program_access_id": 108 }
```

Gunakan `{ "program_access_id": null }` untuk menghapus ketua. Ketua harus sudah menjadi anggota grup.

### Bentuk respons roster

Respons mengikuti envelope API AMS (`success`, `message`, `data`).

```json
{
  "success": true,
  "message": "Participant roster retrieved successfully",
  "data": {
    "rule": { "id": 3, "max_group_size": 8 },
    "groups": [{
      "id": 12,
      "name": "Kelompok A",
      "leader_program_access_id": 108,
      "member_count": 1,
      "members": [{
        "program_access_id": 108,
        "status": "ACTIVE",
        "is_leader": true,
        "user": { "id": 41, "name": "Nama Peserta", "email": "peserta@example.test" }
      }]
    }],
    "available_accesses": []
  }
}
```

## Error behavior

- `401`: token tidak ada atau tidak valid.
- `403`: pengguna tidak memiliki permission endpoint.
- `404`: Program/Batch tidak cocok atau grup tidak berada pada Batch tersebut.
- `422`: input tidak valid, akses tidak aktif/tidak satu batch, kuota penuh, duplikasi penempatan, atau penghapusan grup yang masih berisi peserta.

Anggota dengan akses yang kemudian disuspend, kedaluwarsa, atau diarsipkan tetap tercatat dalam grup dan tetap dihitung terhadap kuota sampai Admin mengeluarkannya secara manual.
