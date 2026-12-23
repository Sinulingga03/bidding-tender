# Rancangan Database & Alur Bidding Tender

Dokumen kerja untuk konfirmasi ke user. Bagian 1-2 = bahan tanya jawab, Bagian 3-5 = draft teknis.

---

## 1. Tiga keputusan yang mengubah desain

| # | Pertanyaan | Opsi A | Opsi B | Dampak |
|---|---|---|---|---|
| 1 | Harga peserta lain terlihat? | **Sealed bid** — peserta hanya lihat "N penawaran masuk" | **Reverse auction** — semua lihat harga terendah berjalan, realtime | Menentukan payload WebSocket, aturan anti-sniping, dan apakah identitas vendor boleh disiarkan |
| 2 | Amplop dokumen | **1 amplop** — admin+teknis+harga sekaligus | **2 amplop** — harga baru dibuka setelah admin/teknis lolos | Menambah state `OPENING` dan kontrol akses dokumen per tahap |
| 3 | Evaluasi pemenang | **Harga terendah otomatis** | **Skoring berbobot** (teknis X% + harga Y%) | Menentukan tabel `evaluations` dipakai atau tidak |

Kalau user jawab "reverse auction", WebSocket jadi wajib. Kalau "sealed bid", WebSocket cukup untuk notifikasi — beban realtime jauh lebih ringan.

---

## 2. Struktur database

### Vendor & akses

```sql
vendors (
  id, user_id NULL, nama, npwp, alamat, email, telepon, kontak_person,
  kategori, status_verifikasi ENUM('PENDING','VERIFIED','BLOCKED'),
  created_at, updated_at
)

vendor_users (          -- kalau 1 vendor boleh punya >1 akun
  id, vendor_id, user_id, role ENUM('owner','bidder','viewer')
)
```

### Tender

```sql
tenders (
  id,
  kode,                                  -- TND-2026-0001, unique
  judul, deskripsi,
  kategori ENUM('BARANG','JASA','KONSULTANSI'),
  metode ENUM('TENDER_TERBUKA','TENDER_TERBATAS','LELANG_TERBALIK','PENUNJUKAN_LANGSUNG'),
  tipe_harga ENUM('TOTAL','PER_ITEM'),
  pagu DECIMAL(18,2),
  pagu_visible BOOLEAN,                  -- HPP ditampilkan ke vendor?
  mata_uang CHAR(3) DEFAULT 'IDR',
  status ENUM('DRAFT','PUBLISHED','REGISTRATION_CLOSED','AANWIJZING',
              'BIDDING_OPEN','BIDDING_CLOSED','OPENING','EVALUATION',
              'NEGOTIATION','AWARDED','FAILED','CANCELLED'),
  harga_terbuka BOOLEAN,                 -- true = reverse auction
  allow_revision BOOLEAN,
  max_revision TINYINT,
  anti_sniping BOOLEAN,
  sniping_window_detik INT DEFAULT 300,
  extend_detik INT DEFAULT 300,
  bid_start_at, bid_end_at,              -- jam penawaran (server time)
  published_at, awarded_at,
  created_by, created_at, updated_at, deleted_at
)

tender_items (
  id, tender_id, no_urut, nama, spesifikasi, satuan,
  qty DECIMAL(18,3), hpp_satuan DECIMAL(18,2)
)

tender_schedules (                       -- timeline yang dicetak ke vendor
  id, tender_id,
  tahap ENUM('REGISTRASI','AANWIJZING','PENAWARAN','PEMBUKAAN','EVALUASI','PENETAPAN'),
  start_at, end_at, keterangan
)

tender_participants (
  id, tender_id, vendor_id,
  status ENUM('INVITED','REGISTERED','REJECTED','WITHDRAWN','DISQUALIFIED'),
  invited_at, registered_at,
  UNIQUE (tender_id, vendor_id)
)
```

### Penawaran

```sql
bids (
  id, tender_id, vendor_id,
  no_penawaran,                          -- BID-2026-0001, unique
  status ENUM('DRAFT','SUBMITTED','WITHDRAWN','VALID','DISQUALIFIED','WINNER','LOSER'),
  harga_total DECIMAL(18,2),
  harga_terkoreksi DECIMAL(18,2),        -- hasil koreksi aritmatik panitia
  is_late BOOLEAN,                       -- submitted setelah bid_end_at
  submitted_at, submitted_ip, user_agent,
  catatan, created_at, updated_at,
  UNIQUE (tender_id, vendor_id)          -- 1 vendor = 1 penawaran aktif
)

bid_items (
  id, bid_id, tender_item_id,
  harga_satuan DECIMAL(18,2), qty DECIMAL(18,3),
  subtotal DECIMAL(18,2), merek, catatan
)

bid_documents (
  id, bid_id,
  jenis ENUM('ADMINISTRASI','TEKNIS','HARGA','LAINNYA'),
  path, original_name, size, sha256, uploaded_at
)

bid_revisions (                          -- append-only, bukti audit
  id, bid_id, harga_sebelum, harga_sesudah, actor_id, alasan, created_at
)
```

### Pendukung

```sql
clarifications (                         -- aanwijzing / tanya-jawab
  id, tender_id, vendor_id, pertanyaan, jawaban,
  is_public BOOLEAN, answered_by, answered_at, created_at
)

evaluations (
  id, tender_id, bid_id,
  jenis ENUM('ADMINISTRASI','TEKNIS','HARGA'),
  skor DECIMAL(5,2), catatan, evaluator_id, created_at
)

awards (
  id, tender_id, bid_id, vendor_id,
  harga_kontrak DECIMAL(18,2),
  no_surat, tanggal_surat, alasan,
  approved_by, approved_at
)

tender_events (                          -- sumber feed realtime + audit trail
  id, tender_id, bid_id NULL, actor_id,
  event,                                 -- 'bid.submitted', 'tender.extended', dst
  payload JSON, created_at
)
```

---

## 3. Alur bidding

```
DRAFT
  │ publish (set jadwal + undang vendor)
  ▼
PUBLISHED ──────────────┐
  │ registrasi tutup     │
  ▼                      │
REGISTRATION_CLOSED      │
  │ aanwijzing           │  batal kapan saja
  ▼                      │  sebelum AWARDED
AANWIJZING               │        │
  │ bid_start_at         │        ▼
  ▼                      │    CANCELLED
BIDDING_OPEN  ◄──────────┘
  │  ← WebSocket aktif di sini
  │ bid_end_at (atau extend anti-sniping)
  ▼
BIDDING_CLOSED
  │
  ▼
OPENING            (2 amplop: buka harga setelah admin/teknis lolos)
  │
  ▼
EVALUATION
  │
  ├─ ada negosiasi ──> NEGOTIATION ──┐
  │                                  │
  ▼                                  ▼
AWARDED  ◄───────────────────────────┘
  │
  └─ tidak ada pemenang ──> FAILED
```

### Status penawaran

```
DRAFT ──submit──> SUBMITTED ──evaluasi──> VALID ──> WINNER
                     │                      └───> LOSER
                     └──> DISQUALIFIED
```

### Aturan keras (guard)

1. **Waktu = server.** Validasi `now() <= tenders.bid_end_at` di backend. Countdown frontend hanya tampilan.
2. **Anti-sniping.** Ada bid masuk dalam `sniping_window_detik` terakhir → `bid_end_at += extend_detik`, catat di `tender_events`, broadcast `tender.extended`.
3. **Anti race condition.** Submit bid dibungkus `DB::transaction()` + `lockForUpdate()` pada row `tenders`. Unique index `(tender_id, vendor_id)` jadi jaring terakhir.
4. **Bid lewat waktu tetap disimpan** dengan `is_late = true`, tidak dihitung. Jangan ditolak mentah — jadi bukti kalau vendor protes.
5. **Revisi** hanya saat `BIDDING_OPEN` dan `allow_revision = true`, maksimal `max_revision`, setiap revisi masuk `bid_revisions`.
6. **Dokumen harga** tidak bisa diakses vendor lain sebelum status `OPENING`.

---

## 4. Kanal & payload WebSocket

Laravel Reverb + Laravel Echo.

| Channel | Siapa | Event | Payload |
|---|---|---|---|
| `private-tender.{id}` | panitia + peserta terdaftar | `tender.status.changed` | `{status, at}` |
| | | `tender.extended` | `{bid_end_at, alasan}` |
| | | `bid.received` | `{vendor_anon, at}` — **tanpa harga** (mode sealed) |
| | | `bid.price.updated` | `{vendor_anon, harga, at}` — hanya jika `harga_terbuka` |
| `presence-tender.{id}` | peserta | — | daftar peserta online |
| `private-vendor.{id}` | vendor itu sendiri | `bid.submitted` | `{no_penawaran, harga_total, sha256}` |
| | | `bid.rejected` | `{alasan}` |

Aturan: pada mode sealed, **identitas vendor dan harga tidak boleh muncul di event yang sama**. Gunakan `vendor_anon` (hash per tender) untuk peringkat.

---

## 5. Output dokumen yang dicetak

| # | Dokumen | Sumber data |
|---|---|---|
| 1 | Jadwal / timeline tender | `tender_schedules` |
| 2 | Berita Acara Aanwijzing (Q&A) | `clarifications` |
| 3 | Berita Acara Pemasukan Dokumen Penawaran | `bids` + `bid_documents` + `submitted_at` |
| 4 | Berita Acara Pembukaan Dokumen Penawaran | `bids`, `bid_items` |
| 5 | Rekap Perbandingan Penawaran (tabel per item) | `bid_items` pivot per vendor |
| 6 | Berita Acara Evaluasi (admin/teknis/harga) | `evaluations` |
| 7 | Berita Acara Penetapan Pemenang + Surat Penunjukan | `awards` |
| 8 | Surat Pemberitahuan Tidak Menang | `bids` status `LOSER` |
| 9 | Rekap aktivitas bidding (bukti sengketa) | `tender_events`, `bid_revisions` |

---

## 6. Konteks Pengadaan Bunker Kapal (Pengganti Chat Meeting + Excel)

Dari observasi proses manual (peserta kirim penawaran lewat chat online meeting lalu moderator rekap ke Excel), sistem ini menggantikan **Excel moderator** menjadi **Live Bidding Room**:

- **Mode paling cocok:** **Reverse Auction / Live Bidding** (atau multi-ronde). Peserta langsung input angka di web, sistem otomatis urutkan peringkat dan tampilkan harga terendah berjalan (atau status posisi peringkat) secara realtime via WebSocket — tanpa moderator copy-paste chat.
- **Role Moderator/Panitia di Room:** tombol **Mulai / Pause / Extend / Tutup Sesi**, lihat semua log bid masuk detik-per-detik, dan **1-klik Export Excel + Berita Acara** saat sesi selesai.
- **Atribut khusus bunker kapal** yang perlu ditambahkan di `tenders` / `tender_items`:
  - Jenis BBM (`HSD`, `MFO`, `MGO`, `B35`, dll) & satuan (`Liter`, `KL`, `MT`).
  - Pelabuhan / lokasi serah (`Port / Anchorage / Jetty`) & jadwal pasok (`Laycan / ETA`).
  - Metode kirim (`Bunker Barge / STS`, `Tank Truck`, `Ex-Pipe`).
  - Komponen harga: apakah harga bid sudah termasuk **PPN, PBBKB, dan biaya barging/delivery** atau harga dasar saja.

---

## 7. Pertanyaan untuk user

1. Metode: **reverse auction terbuka** (semua lihat harga terendah realtime), **peringkat saja** (vendor cuma lihat dirinya peringkat berapa + harga terendah, tanpa lihat vendor lain), atau **multi-ronde** (ronde 1 → ronde 2 → final)?
2. **1 amplop** atau **2 amplop**?
3. Peserta boleh **revisi penawaran** selama window? Berapa kali / bebas selama timer jalan?
4. **Anti-sniping** dipakai? Window berapa menit, extend berapa menit? (Dan apakah moderator butuh tombol **manual extend / pause** saat sesi live?)
5. Pemenang: **harga terendah** atau **skoring berbobot**? Kalau skoring, bobotnya?
6. Ada tahap **negosiasi** setelah evaluasi, atau langsung tetapkan?
7. Vendor masuk lewat **registrasi mandiri** (verifikasi admin) atau **undangan admin** saja?
8. **Pagu/HPP** ditampilkan ke vendor atau disembunyikan?
9. **PPN, PBBKB, dan ongkos barging/delivery** masuk ke harga penawaran saat bidding atau dihitung terpisah?
10. Pemenang otomatis jadi **PO** di sistem RFQ→PO→Invoice yang sudah ada, atau input manual?
11. Dokumen pakai **tanda tangan basah** (print + scan) atau **e-sign/QR**?
12. Format **nomor surat** dan **nomor berita acara** — ikut pola yang sudah berlaku di perusahaan?
