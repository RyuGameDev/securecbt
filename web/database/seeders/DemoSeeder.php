<?php

namespace Database\Seeders;

use App\Models\Exam;
use App\Models\User;
use App\Services\Exams\AnswerStore;
use App\Services\Exams\AttemptGateway;
use App\Services\Exams\ExamBuilder;
use App\Services\Exams\Finalizer;
use App\Services\Exams\SecurityFloor;
use App\Services\Grading\Gradebook;
use App\Services\Media\MediaStore;
use App\Services\Questions\QuestionBank;
use App\Support\Academics;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DemoSeeder extends Seeder
{
    public function run(): void
    {
        throw new \DomainException('Gunakan php artisan cbt:demo agar kredensial acak dapat ditampilkan sekali.');
    }

    public function populate(bool $load): array
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (! app()->runningInConsole() || ! app()->environment('local', 'demo') ||
            ! in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true) ||
            ! in_array(DB::connection()->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true) ||
            ($load && ! str_ends_with(DB::connection()->getDatabaseName(), '_load_test'))) {
            throw new \DomainException('Seeder hanya tersedia pada instalasi dan basis data demo lokal. Periksa APP_ENV, APP_URL dan DB_HOST.');
        }
        if (config('media.disk') !== 'local' || ! isset(app(SecurityFloor::class)->choices()['PRACTICE'])) {
            throw new \DomainException('Gunakan MEDIA_DISK=local, EXAM_STRICT_MODE=false dan EXAM_ALLOW_REGULAR_BROWSER=true hanya di instalasi demo.');
        }

        return DB::transaction(function () use ($load) {
            foreach (['users', 'academic_years', 'classrooms', 'exam_rooms', 'subjects', 'exams', 'media_files'] as $table) {
                if (DB::table($table)->exists()) {
                    throw new \DomainException('Data sudah ada. Gunakan instalasi demo baru yang kosong.');
                }
            }
            $year = now()->month >= 7 ? now()->year : now()->year - 1;
            $yearId = DB::table('academic_years')->insertGetId(['name' => $year.'/'.($year + 1), 'active' => 1]);
            $semester = DB::table('semesters')->insertGetId(['academic_year_id' => $yearId, 'name' => now()->month >= 7 ? 'Ganjil' : 'Genap']);
            $classes = [];
            foreach (['X', 'XI', 'XII'] as $level) {
                $levelId = DB::table('grade_levels')->where('name', $level)->value('id') ?? throw new \DomainException('Tingkat kelas bawaan tidak ditemukan.');
                foreach ([1, 2] as $i) {
                    $classes[] = DB::table('classrooms')->insertGetId(['academic_year_id' => $yearId, 'grade_level_id' => $levelId, 'code' => $level.'-'.$i]);
                }
            }
            $room = DB::table('exam_rooms')->insertGetId(['code' => 'LAB-1', 'name' => 'Laboratorium Komputer']);
            DB::table('exam_rooms')->insert(['code' => 'R-2', 'name' => 'Ruang Belajar 2']);
            $access = [];
            [, $access['developer']] = $this->person('developer', 'admin.demo', 'Administrator Demo');
            $proctors = [];
            foreach (['A', 'B', 'C', 'D'] as $index => $code) {
                [$u,$login] = $this->person('pengawas', 'pengawas.'.strtolower($code), 'Pengawas Ruang '.$code, ['proctor_code' => 'P0'.($index + 1)]);
                $proctors[] = $u->id;
                $access['proctors'][] = $login;
            }
            $access['pengawas'] = $access['proctors'][0];
            foreach (['MTK' => 'Matematika', 'BIN' => 'Bahasa Indonesia', 'BIG' => 'Bahasa Inggris', 'INF' => 'Informatika', 'FIS' => 'Fisika', 'BIO' => 'Biologi'] as $code => $name) {
                $subject = DB::table('subjects')->insertGetId(['code' => $code, 'name' => $name]);
                [$u,$login] = $this->person('guru', 'guru.'.strtolower($code), 'Guru '.$name, ['teacher_code' => 'G-'.$code]);
                foreach ($classes as $class) {
                    $id = DB::table('teaching_assignments')->insertGetId(['classroom_id' => $class, 'semester_id' => $semester, 'subject_id' => $subject, 'user_id' => $u->id]);
                    if ($code === 'MTK' && $class === $classes[0]) {
                        $teacher = $u;
                        $assignment = $id;
                        $access['guru'] = $login;
                    }
                }
            }
            $students = [];
            $count = $load ? 500 : 100;
            for ($i = 1; $i <= $count; $i++) {
                $nis = sprintf('%06d', $i);
                [$student,$login] = $this->person('siswa', $nis, 'Peserta '.sprintf('%03d', $i), ['nis' => $nis, 'nisn' => sprintf('%010d', $i)]);
                $class = $load ? 0 : intdiv(($i - 1) * count($classes), $count);
                Academics::enroll($student, $classes[$class]);
                if ($class === 0) {
                    $students[] = $student;
                    $access['students'][] = $login;
                }
            }
            $access['siswa'] = $access['students'][0];
            $ids = $this->questions($teacher, $assignment);
            $builder = app(ExamBuilder::class);
            $fields = [
                'assignment_id' => $assignment, 'title' => 'Latihan numerasi dan aljabar', 'kind' => 'latihan', 'room_id' => $room,
                'instructions' => 'Baca setiap soal dengan saksama. Tandai nomor yang masih diragukan dan periksa kembali jawaban sebelum mengumpulkan.',
                'starts_at' => now()->subMinutes(5)->toDateTimeString(), 'ends_at' => now()->addDays(30)->toDateTimeString(),
                'duration' => 60, 'max_attempts' => 10, 'max_score' => 100, 'minimum_score' => 75, 'mode' => 'PRACTICE', 'navigation' => 'free',
                'proctors' => $proctors, 'selection' => 'manual', 'question_ids' => $ids, 'shuffle_questions' => 1, 'shuffle_options' => 1,
                'allow_review' => 1, 'show_explanation' => 1, 'allow_extra_time' => 1,
            ];
            $open = $builder->draft($teacher, $fields);
            $builder->schedule($teacher, $open);
            $access['exam'] = $open->id;
            $access['assignment'] = $assignment;
            if (! $load) {
                $previous = $builder->draft($teacher, ['title' => 'Asesmen awal matematika', 'kind' => 'harian', 'question_ids' => array_slice($ids, 0, 6), 'max_attempts' => 1] + $fields);
                $builder->schedule($teacher, $previous);
                $this->results($previous->refresh(), $students);
                $builder->end($teacher, $previous, 'close');
                app(Gradebook::class)->publish($teacher, $previous, true);
                $access['closed'] = $previous->id;
                $future = $builder->draft($teacher, [
                    'title' => 'Simulasi ujian terawasi', 'kind' => 'tryout', 'mode' => 'STRICT', 'max_attempts' => 1,
                    'starts_at' => now()->addWeek()->toDateTimeString(), 'ends_at' => now()->addWeek()->addHours(2)->toDateTimeString(),
                ] + $fields);
                $builder->schedule($teacher, $future);
                $access['strict'] = $future->id;
            }

            return $access;
        });
    }

    private function person(string $role, string $username, string $name, array $fields = []): array
    {
        $password = Str::random(20);
        $user = User::create($fields + compact('username', 'name', 'password') + ['status' => 'aktif', 'must_change' => false]);
        $user->setRoles([$role]);

        return [$user->refresh(), compact('username', 'password')];
    }

    private function questions(User $teacher, int $assignment): array
    {
        $up = $this->diagram($teacher, true);
        $down = $this->diagram($teacher, false);
        $rising = '<img src="/media/'.$up.'" alt="Grafik garis melalui (0, 1) dan (3, 4)">';
        $falling = '<img src="/media/'.$down.'" alt="Grafik garis melalui (0, 4) dan (3, 1)">';
        $items = [
            ['kind' => 'single', 'topic' => 'Fungsi linear', 'body' => '<p>Manakah grafik yang sesuai dengan fungsi \( f(x) = x + 1 \)?</p>',
                'options' => [['html' => $rising, 'correct' => 1], ['html' => $falling]], 'explanation' => 'Grafik memotong sumbu vertikal di 1 dan memiliki gradien positif satu.'],
            ['kind' => 'numeric', 'topic' => 'Fungsi linear', 'body' => '<p>Amati kedua titik pada grafik. Berapa gradien garis tersebut?</p>'.$falling,
                'number' => -1, 'tolerance' => 0.001, 'explanation' => 'Gradien adalah perubahan ordinat dibagi perubahan absis, yaitu \( (1-4)/(3-0)=-1 \).'],
            ['kind' => 'boolean', 'topic' => 'Bilangan', 'body' => 'Hasil perkalian dua bilangan bulat negatif selalu positif.', 'truth' => 'true', 'explanation' => 'Dua faktor bertanda negatif menghasilkan perkalian positif.'],
            ['kind' => 'multiple', 'topic' => 'Bilangan', 'body' => 'Pilih semua bilangan prima berikut.', 'options' => [['html' => '11', 'correct' => 1], ['html' => '15'], ['html' => '17', 'correct' => 1], ['html' => '21']],
                'explanation' => 'Bilangan 11 dan 17 hanya mempunyai dua faktor positif.'],
            ['kind' => 'short', 'topic' => 'Statistika', 'body' => 'Dalam statistika, apa nama nilai yang paling sering muncul dalam suatu himpunan data?',
                'accepted' => 'modus', 'explanation' => 'Modus merupakan nilai dengan frekuensi tertinggi.'],
            ['kind' => 'matching', 'topic' => 'Aljabar', 'body' => 'Pasangkan setiap persamaan dengan penyelesaiannya.',
                'options' => [['left' => '\(x+2=5\)', 'html' => '3'], ['left' => '\(2x=10\)', 'html' => '5'], ['left' => '\(x-3=4\)', 'html' => '7']],
                'explanation' => 'Terapkan operasi yang sama pada kedua ruas hingga tersisa variabel x.'],
            ['kind' => 'essay', 'topic' => 'Aljabar', 'difficulty' => 'sedang', 'body' => '<p>Harga dua buku dan sebuah pulpen adalah Rp17.000. Harga satu buku dan dua pulpen adalah Rp13.000.</p><p>Tentukan harga satu buku dan satu pulpen. Jelaskan cara memperoleh jawaban Anda.</p>',
                'rubric' => 'Model persamaan 1 poin, proses penyelesaian 2 poin, kesimpulan dengan satuan 1 poin.', 'weight' => 4, 'explanation' => 'Harga satu buku Rp7.000 dan satu pulpen Rp3.000.'],
        ];

        return array_map(fn ($item) => app(QuestionBank::class)->save($teacher, $item + [
            'assignment_id' => $assignment, 'difficulty' => 'mudah', 'state' => 'ready', 'weight' => 1, 'shuffle' => 1, 'partial' => 1, 'tags' => 'Simulasi',
        ])->id, $items);
    }

    private function diagram(User $teacher, bool $rising): string
    {
        $image = imagecreatetruecolor(252, 182);
        $paper = imagecolorallocate($image, 255, 255, 255);
        $axis = imagecolorallocate($image, 49, 74, 91);
        $grid = imagecolorallocate($image, 220, 229, 236);
        $blue = imagecolorallocate($image, 22, 90, 149);
        imagefill($image, 0, 0, $paper);
        for ($i = 0; $i <= 4; $i++) {
            $x = 32 + 48 * $i;
            $y = 152 - 32 * $i;
            imageline($image, $x, 12, $x, 152, $grid);
            imageline($image, 32, $y, 232, $y, $grid);
            imagestring($image, 4, $x - 4, 157, (string) $i, $axis);
            if ($i) {
                imagestring($image, 4, 13, $y - 7, (string) $i, $axis);
            }
        }
        imageline($image, 32, 10, 32, 152, $axis);
        imageline($image, 32, 152, 235, 152, $axis);
        imagesetthickness($image, 3);
        $a = $rising ? 120 : 24;
        $b = $rising ? 24 : 120;
        imageline($image, 32, $a, 176, $b, $blue);
        imagefilledellipse($image, 32, $a, 9, 9, $blue);
        imagefilledellipse($image, 176, $b, 9, 9, $blue);
        $file = tempnam(sys_get_temp_dir(), 'cbt');
        try {
            imagepng($image, $file);

            return app(MediaStore::class)->upload($teacher, new UploadedFile($file, 'grafik.png', 'image/png', null, true))->id;
        } finally {
            if ($file && is_file($file)) {
                unlink($file);
            }
        }
    }

    private function results(Exam $exam, array $students): void
    {
        $store = app(AnswerStore::class);
        $gateway = app(AttemptGateway::class);
        foreach ($students as $index => $student) {
            $request = Request::create('/', 'POST');
            $request->setUserResolver(fn () => $student);
            $request->setLaravelSession(app('session')->driver());
            $request->session()->setId(Str::random(40));
            $attempt = $gateway->start($request, $exam);
            for ($i = 1; $i <= $exam->question_count; $i++) {
                $attempt->update(['position' => $i]);
                $q = $store->present($store->question($attempt, $i));
                $correct = ($index + $i) % ($index % 4 + 2) !== 0;
                $answer = match ($q['kind']) {
                    'numeric' => $correct ? '-1' : '1',
                    'short' => $correct ? 'Modus' : 'Median',
                    'boolean' => $correct ? 'true' : 'false',
                    'single' => collect($q['options'])->first(fn ($o) => str_contains($o['html'], '(0, 1)') === $correct)['id'],
                    'multiple' => collect($q['options'])->filter(fn ($o) => in_array(strip_tags($o['html']), ['11', '17']) === $correct)->pluck('id')->values()->all(),
                    'matching' => array_combine(array_column($q['prompts'], 'id'), array_map(fn ($n) => collect($q['options'])->first(fn ($o) => strip_tags($o['html']) === $n)['id'], $correct ? ['3', '5', '7'] : ['7', '3', '5'])),
                };
                $store->save($attempt,['position' => $i, 'question_id' => $q['id'], 'answer' => $answer, 'flagged' => false, 'revision' => 0, 'request_id' => (string) Str::uuid()]);
            }
            app(Finalizer::class)->finish($attempt,false);
        }
    }
}
