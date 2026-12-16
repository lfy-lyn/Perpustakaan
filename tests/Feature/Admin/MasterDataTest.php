<?php

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Detail_Peminjaman;
use App\Models\Eksemplar;
use App\Models\Kategori;
use App\Models\Peminjaman;
use App\Models\Penerbit;
use App\Models\Rak;
use App\Models\User;
use Livewire\Livewire;

function buatPeminjamanUntuk(Eksemplar $eksemplar, bool $sudahKembali): Detail_Peminjaman
{
    $anggota = Anggota::create([
        'no_anggota' => 'A-'.uniqid(),
        'nama' => 'Anggota Uji',
        'tanggal_daftar' => now()->toDateString(),
    ]);

    $peminjaman = Peminjaman::create([
        'user_id' => User::factory()->petugas()->create()->id,
        'anggota_id' => $anggota->id,
        'tanggal_pinjam' => now(),
    ]);

    return Detail_Peminjaman::create([
        'peminjaman_id' => $peminjaman->id,
        'eksemplar_id' => $eksemplar->id,
        'tanggal_jatuh_tempo' => now()->addDays(7),
        'tanggal_dikembalikan' => $sudahKembali ? now() : null,
    ]);
}

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

$halaman = [
    'buku' => 'admin.buku.index',
    'eksemplar' => 'admin.eksemplar.index',
    'kategori' => 'admin.kategori.index',
    'penerbit' => 'admin.penerbit.index',
    'rak' => 'admin.rak.index',
];

// --- Hak akses ---

foreach ($halaman as $nama => $rute) {
    it("mengizinkan admin membuka halaman {$nama}", function () use ($rute) {
        $this->actingAs($this->admin)->get(route($rute))->assertOk();
    });

    it("menolak petugas membuka halaman {$nama}", function () use ($rute) {
        $this->actingAs(User::factory()->petugas()->create())->get(route($rute))->assertForbidden();
    });

    it("mengarahkan tamu dari halaman {$nama} ke login", function () use ($rute) {
        $this->get(route($rute))->assertRedirect(route('login'));
    });
}

it('menolak action master data dari petugas', function () {
    $this->actingAs(User::factory()->petugas()->create());
    $kategori = Kategori::factory()->create();
    $eksemplar = Eksemplar::factory()->create();

    Livewire::test('pages::admin.kategori.index')->call('delete', $kategori->id)->assertForbidden();
    Livewire::test('pages::admin.penerbit.index')->call('create')->assertForbidden();
    Livewire::test('pages::admin.rak.index')->call('create')->assertForbidden();
    Livewire::test('pages::admin.buku.index')->call('create')->assertForbidden();
    Livewire::test('pages::admin.eksemplar.index')->call('create')->assertForbidden();
    Livewire::test('pages::admin.eksemplar.index')->call('openStatusModal', $eksemplar->id)->assertForbidden();
    Livewire::test('pages::admin.eksemplar.index')->call('saveStatus')->assertForbidden();

    expect(Kategori::find($kategori->id))->not->toBeNull();
});

// --- Kategori ---

it('menambah, mengubah, dan mencari kategori', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.kategori.index')
        ->call('create')
        ->set('nama', 'Sains')
        ->call('save')
        ->assertHasNoErrors();

    $kategori = Kategori::where('nama', 'Sains')->firstOrFail();

    Livewire::test('pages::admin.kategori.index')
        ->call('edit', $kategori->id)
        ->set('nama', 'Sains Terapan')
        ->call('save')
        ->assertHasNoErrors()
        ->set('search', 'Terapan')
        ->assertSee('Sains Terapan');

    expect($kategori->fresh()->nama)->toBe('Sains Terapan');
});

it('menolak nama kategori ganda', function () {
    Kategori::factory()->create(['nama' => 'Sejarah']);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.kategori.index')
        ->set('nama', 'Sejarah')
        ->call('save')
        ->assertHasErrors(['nama']);
});

it('tidak menghapus kategori yang dipakai buku, termasuk buku yang diarsipkan', function () {
    $buku = Buku::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.kategori.index')->call('delete', $buku->kategori_id);
    expect(Kategori::find($buku->kategori_id))->not->toBeNull();

    $buku->delete();

    Livewire::test('pages::admin.kategori.index')->call('delete', $buku->kategori_id);
    expect(Kategori::find($buku->kategori_id))->not->toBeNull();
});

it('menghapus kategori yang tidak dipakai', function () {
    $kategori = Kategori::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.kategori.index')->call('delete', $kategori->id);

    expect(Kategori::find($kategori->id))->toBeNull();
});

// --- Penerbit ---

it('menambah dan mengubah penerbit', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.penerbit.index')
        ->call('create')
        ->set('nama', 'Erlangga')
        ->set('alamat', 'Jakarta')
        ->set('no_telp', '021-555-1234')
        ->call('save')
        ->assertHasNoErrors();

    $penerbit = Penerbit::where('nama', 'Erlangga')->firstOrFail();

    Livewire::test('pages::admin.penerbit.index')
        ->call('edit', $penerbit->id)
        ->set('alamat', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($penerbit->fresh()->alamat)->toBeNull();
});

it('memvalidasi nomor telepon penerbit', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.penerbit.index')
        ->set('nama', 'Penerbit X')
        ->set('no_telp', 'abc')
        ->call('save')
        ->assertHasErrors(['no_telp']);
});

it('tidak menghapus penerbit yang masih punya buku', function () {
    $buku = Buku::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.penerbit.index')->call('delete', $buku->penerbit_id);

    expect(Penerbit::find($buku->penerbit_id))->not->toBeNull();
});

it('menghapus penerbit tanpa buku', function () {
    $penerbit = Penerbit::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.penerbit.index')->call('delete', $penerbit->id);

    expect(Penerbit::find($penerbit->id))->toBeNull();
});

// --- Rak ---

it('menambah rak dan menolak kode ganda', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.rak.index')
        ->set('kode_rak', 'RK-900')
        ->set('nama_rak', 'Rak Fiksi')
        ->set('lokasi', 'Lantai 2')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test('pages::admin.rak.index')
        ->set('kode_rak', 'RK-900')
        ->set('nama_rak', 'Rak Lain')
        ->set('lokasi', 'Lantai 3')
        ->call('save')
        ->assertHasErrors(['kode_rak']);

    expect(Rak::where('kode_rak', 'RK-900')->count())->toBe(1);
});

it('tidak menghapus rak yang masih berisi eksemplar', function () {
    $eksemplar = Eksemplar::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.rak.index')->call('delete', $eksemplar->rak_id);

    expect(Rak::find($eksemplar->rak_id))->not->toBeNull();
});

it('menghapus rak kosong', function () {
    $rak = Rak::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.rak.index')->call('delete', $rak->id);

    expect(Rak::find($rak->id))->toBeNull();
});

// --- Buku ---

it('menambah buku dengan relasi kategori dan penerbit', function () {
    $kategori = Kategori::factory()->create();
    $penerbit = Penerbit::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.buku.index')
        ->call('create')
        ->set('isbn', '9786020000001')
        ->set('judul', 'Belajar Laravel')
        ->set('pengarang', 'Penulis Uji')
        ->set('tahun_terbit', '2024')
        ->set('jumlah_halaman', '300')
        ->set('kategori_id', (string) $kategori->id)
        ->set('penerbit_id', (string) $penerbit->id)
        ->call('save')
        ->assertHasNoErrors();

    $buku = Buku::where('isbn', '9786020000001')->firstOrFail();

    expect($buku->kategori->is($kategori))->toBeTrue()
        ->and($buku->penerbit->is($penerbit))->toBeTrue();
});

it('menyimpan harga penggantian pada buku', function () {
    $kategori = Kategori::factory()->create();
    $penerbit = Penerbit::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.buku.index')
        ->call('create')
        ->set('isbn', '9786020000011')
        ->set('judul', 'Buku Berganti Harga')
        ->set('pengarang', 'Penulis Uji')
        ->set('tahun_terbit', '2024')
        ->set('jumlah_halaman', '200')
        ->set('kategori_id', (string) $kategori->id)
        ->set('penerbit_id', (string) $penerbit->id)
        ->set('harga_penggantian', '150000.50')
        ->call('save')
        ->assertHasNoErrors();

    expect(Buku::where('isbn', '9786020000011')->firstOrFail()->harga_penggantian)
        ->toBe('150000.50');
});

it('memvalidasi isbn unik dan field wajib pada buku', function () {
    $ada = Buku::factory()->create(['isbn' => '9786020000002']);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.buku.index')
        ->set('isbn', '9786020000002')
        ->call('save')
        ->assertHasErrors(['isbn', 'judul', 'pengarang', 'tahun_terbit', 'jumlah_halaman', 'kategori_id', 'penerbit_id']);

    Livewire::test('pages::admin.buku.index')
        ->call('edit', $ada->id)
        ->call('save')
        ->assertHasNoErrors();
});

it('menolak tahun terbit di masa depan', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.buku.index')
        ->set('tahun_terbit', (string) (now()->year + 1))
        ->call('save')
        ->assertHasErrors(['tahun_terbit']);
});

it('mencari dan memfilter buku', function () {
    $kategoriA = Kategori::factory()->create();
    $kategoriB = Kategori::factory()->create();
    Buku::factory()->create(['judul' => 'Pemrograman Web', 'kategori_id' => $kategoriA->id]);
    Buku::factory()->create(['judul' => 'Memasak Nusantara', 'kategori_id' => $kategoriB->id]);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.buku.index')
        ->set('search', 'Pemrograman')
        ->assertSee('Pemrograman Web')
        ->assertDontSee('Memasak Nusantara')
        ->set('search', '')
        ->set('kategoriFilter', (string) $kategoriB->id)
        ->assertSee('Memasak Nusantara')
        ->assertDontSee('Pemrograman Web');
});

it('menghitung ketersediaan buku dari eksemplar berstatus tersedia', function () {
    $buku = Buku::factory()->create();
    $rak = Rak::factory()->create();
    Eksemplar::factory()->count(2)->create(['buku_id' => $buku->id, 'rak_id' => $rak->id]);
    Eksemplar::factory()->status('rusak')->create(['buku_id' => $buku->id, 'rak_id' => $rak->id]);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.buku.index')->assertSee('2 / 3');
});

it('mengarsipkan buku beserta eksemplarnya jika tidak punya histori', function () {
    $eksemplar = Eksemplar::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.buku.index')->call('delete', $eksemplar->buku_id);

    expect(Buku::find($eksemplar->buku_id))->toBeNull()
        ->and(Buku::withTrashed()->find($eksemplar->buku_id))->not->toBeNull()
        ->and(Eksemplar::find($eksemplar->id))->toBeNull()
        ->and(Eksemplar::withTrashed()->find($eksemplar->id))->not->toBeNull();
});

it('tidak menghapus buku yang punya histori peminjaman', function () {
    $eksemplar = Eksemplar::factory()->create();
    buatPeminjamanUntuk($eksemplar, sudahKembali: true);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.buku.index')->call('delete', $eksemplar->buku_id);

    expect(Buku::find($eksemplar->buku_id))->not->toBeNull()
        ->and(Eksemplar::find($eksemplar->id))->not->toBeNull();
});

it('menampilkan detail buku beserta eksemplarnya', function () {
    $eksemplar = Eksemplar::factory()->create(['kode_eksemplar' => 'EKS-DETAIL-1']);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.buku.index')
        ->call('showDetail', $eksemplar->buku_id)
        ->assertSee('EKS-DETAIL-1')
        ->assertSee($eksemplar->buku->judul);
});

// --- Eksemplar ---

it('menambah eksemplar untuk buku tertentu dengan kode unik', function () {
    $buku = Buku::factory()->create();
    $rak = Rak::factory()->create();
    $this->actingAs($this->admin);

    $test = Livewire::test('pages::admin.eksemplar.index')
        ->call('create')
        ->assertSet('buku_id', '');

    $test->set('buku_id', (string) $buku->id);

    expect($test->get('kode_eksemplar'))->not->toBe('');

    $test->set('rak_id', (string) $rak->id)->call('save')->assertHasNoErrors();

    $eksemplar = Eksemplar::where('buku_id', $buku->id)->firstOrFail();

    expect($eksemplar->status)->toBe('tersedia')
        ->and($eksemplar->rak->is($rak))->toBeTrue();
});

it('menolak kode eksemplar ganda', function () {
    $ada = Eksemplar::factory()->create(['kode_eksemplar' => 'KODE-1']);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')
        ->set('buku_id', (string) $ada->buku_id)
        ->set('rak_id', (string) $ada->rak_id)
        ->set('kode_eksemplar', 'KODE-1')
        ->call('save')
        ->assertHasErrors(['kode_eksemplar']);
});

it('tidak membolehkan status dipinjam dipilih saat menambah eksemplar', function () {
    $buku = Buku::factory()->create();
    $rak = Rak::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')
        ->call('create')
        ->set('buku_id', (string) $buku->id)
        ->set('rak_id', (string) $rak->id)
        ->set('kode_eksemplar', 'EKS-INVALID-STATUS')
        ->set('status', 'dipinjam')
        ->call('save')
        ->assertHasErrors(['status']);
});

it('tidak mengubah status eksemplar saat menyimpan data edit', function () {
    $eksemplar = Eksemplar::factory()->create();
    $rakBaru = Rak::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')
        ->call('edit', $eksemplar->id)
        ->set('rak_id', (string) $rakBaru->id)
        ->set('kode_eksemplar', 'KODE-EDIT-1')
        ->set('status', 'rusak')
        ->call('save')
        ->assertHasNoErrors();

    expect($eksemplar->fresh()->status)->toBe('tersedia')
        ->and($eksemplar->fresh()->rak_id)->toBe($rakBaru->id)
        ->and($eksemplar->fresh()->kode_eksemplar)->toBe('KODE-EDIT-1');
});

it('mengubah status eksemplar melalui kontrol status terpisah', function () {
    $eksemplar = Eksemplar::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')
        ->call('openStatusModal', $eksemplar->id)
        ->assertSet('showStatusModal', true)
        ->set('statusBaru', 'rusak')
        ->call('saveStatus')
        ->assertHasNoErrors()
        ->assertSet('showStatusModal', false);

    expect($eksemplar->fresh()->status)->toBe('rusak');
});

it('menutup modal status lewat tombol tutup tanpa menyimpan perubahan', function () {
    $eksemplar = Eksemplar::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')
        ->call('openStatusModal', $eksemplar->id)
        ->set('statusBaru', 'rusak')
        ->assertSee('<button type="button" wire:click="closeStatusModal"', false)
        ->call('closeStatusModal')
        ->assertSet('showStatusModal', false)
        ->assertSet('statusBaru', 'tersedia');

    expect($eksemplar->fresh()->status)->toBe('tersedia');
});

it('menolak status transaksi lewat kontrol status manual', function () {
    $eksemplar = Eksemplar::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')
        ->call('openStatusModal', $eksemplar->id)
        ->set('statusBaru', 'dipinjam')
        ->call('saveStatus')
        ->assertHasErrors(['statusBaru']);

    expect($eksemplar->fresh()->status)->toBe('tersedia');
});

it('mengunci eksemplar yang sedang dipinjam dari ubah dan hapus', function () {
    $eksemplar = Eksemplar::factory()->status('dipinjam')->create();
    buatPeminjamanUntuk($eksemplar, sudahKembali: false);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')
        ->call('edit', $eksemplar->id)
        ->assertSet('showModal', false)
        ->call('openStatusModal', $eksemplar->id)
        ->assertSet('showStatusModal', false)
        ->call('delete', $eksemplar->id);

    expect(Eksemplar::find($eksemplar->id))->not->toBeNull()
        ->and($eksemplar->fresh()->status)->toBe('dipinjam');
});

it('tidak menghapus eksemplar yang punya histori peminjaman', function () {
    $eksemplar = Eksemplar::factory()->create();
    buatPeminjamanUntuk($eksemplar, sudahKembali: true);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')->call('delete', $eksemplar->id);

    expect(Eksemplar::find($eksemplar->id))->not->toBeNull();
});

it('menghapus eksemplar tanpa histori', function () {
    $eksemplar = Eksemplar::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')->call('delete', $eksemplar->id);

    expect(Eksemplar::find($eksemplar->id))->toBeNull();
});

it('mencari dan memfilter eksemplar berdasarkan status', function () {
    $tersedia = Eksemplar::factory()->create(['kode_eksemplar' => 'KODE-TERSEDIA']);
    $rusak = Eksemplar::factory()->status('rusak')->create(['kode_eksemplar' => 'KODE-RUSAK']);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.eksemplar.index')
        ->set('statusFilter', 'rusak')
        ->assertSee('KODE-RUSAK')
        ->assertDontSee('KODE-TERSEDIA')
        ->set('statusFilter', '')
        ->set('search', 'TERSEDIA')
        ->assertSee('KODE-TERSEDIA')
        ->assertDontSee('KODE-RUSAK');
});

it('menampilkan seluruh menu master data pada sidebar admin', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertSee('Eksemplar')
        ->assertSee('Penerbit')
        ->assertSee(route('admin.rak.index'), false);
});
