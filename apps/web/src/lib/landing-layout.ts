export type LandingSection = {
  id: string;
  type:
    | 'hero'
    | 'features'
    | 'featured_programs'
    | 'exam_cta'
    | 'benefits'
    | 'content_showcase'
    | 'custom_code'
    | 'banner'
    | 'content_columns';
  name: string;
  enabled: boolean;
  order: number;
  column_span?: 'full' | 'half' | 'third';
  data: any;
};

export const DEFAULT_LANDING_SECTIONS: LandingSection[] = [
  {
    id: 'hero',
    type: 'hero',
    name: 'Hero Section',
    enabled: true,
    order: 1,
    data: {
      badge_text: 'Platform Belajar Masa Depan',
      headline: 'Bangun Karir Impianmu Bersama',
      highlight_word: 'Arkanin',
      subheadline: 'Platform edukasi terintegrasi untuk meningkatkan skill coding, desain, dan manajemenmu dengan kurikulum industri terbaik.',
      social_proof_text: '1,000+ Siswa Bergabung',
      primary_cta: { label: 'Mulai Belajar', url: '/programs' },
      secondary_cta: { label: 'Daftar Akun', url: '/auth/register' },
      secondary_cta_auth: { label: 'Ikuti Ujian', url: '/exams' },
    },
  },
  {
    id: 'features',
    type: 'features',
    name: 'Keunggulan Utama',
    enabled: true,
    order: 2,
    data: {
      items: [
        { icon: 'BookOpen', title: 'Kurikulum Terupdate', desc: 'Materi disusun sesuai standar industri terkini dan selalu diperbarui.', accent: 'chart-2' },
        { icon: 'Users', title: 'Mentor Expert', desc: 'Belajar langsung dari praktisi yang berpengalaman di bidangnya.', accent: 'chart-3' },
        { icon: 'Trophy', title: 'Sertifikat Resmi', desc: 'Dapatkan sertifikat kompetensi yang diakui setelah lulus ujian.', accent: 'chart-4' },
      ],
    },
  },
  {
    id: 'featured_programs',
    type: 'featured_programs',
    name: 'Program Unggulan',
    enabled: true,
    order: 3,
    data: {
      title: 'Program Unggulan',
      subtitle: 'Pilihan terbaik untuk memulai karir profesionalmu.',
      limit: 4,
      selection_mode: 'latest',
      sort_by: 'newest',
      cta: { label: 'Lihat Semua Program', url: '/programs' },
    },
  },
  {
    id: 'exam_cta',
    type: 'exam_cta',
    name: 'Banner CTA Ujian',
    enabled: true,
    order: 4,
    data: {
      title: 'Uji Kemampuanmu Sekarang',
      description: 'Ikuti ujian sertifikasi untuk memvalidasi skill yang telah kamu pelajari. Dapatkan sertifikat resmi yang diakui industri.',
      cta: { label: 'Lihat Daftar Ujian', url: '/exams' },
    },
  },
  {
    id: 'benefits',
    type: 'benefits',
    name: 'Kenapa Memilih Arkanin',
    enabled: true,
    order: 5,
    data: {
      title: 'Kenapa Memilih Arkanin?',
      items: [
        'Akses materi selamanya tanpa batas waktu',
        'Konsultasi langsung dengan mentor',
        'Proyek portofolio dunia nyata',
        'Komunitas belajar yang aktif',
        'Sertifikat kompetensi resmi',
      ],
      stats: [
        { icon: 'PlayCircle', value: '50+', label: 'Kelas Premium' },
        { icon: 'Users', value: '10k+', label: 'Member Aktif' },
        { icon: 'Star', value: '4.9', label: 'Rating Rata-rata' },
        { icon: 'ShieldCheck', value: '100%', label: 'Jaminan Kualitas' },
      ],
    },
  },
];
