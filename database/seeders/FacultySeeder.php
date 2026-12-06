<?php

namespace Database\Seeders;

use App\Models\Faculty;
use Illuminate\Database\Seeder;

class FacultySeeder extends Seeder
{
    /**
     * Seed the default university faculties.
     */
    public function run(): void
    {
        $faculties = [
            [
                'slug' => 'engineering',
                'name' => 'Faculty of Engineering',
                'short_name' => 'Engineering',
                'image' => '/images/about/fac-engineering.png',
                'description' => 'Prepares future engineers through laboratory-based instruction, systems design, and applied engineering projects across core technical disciplines.',
                'is_active' => true,
            ],
            [
                'slug' => 'it',
                'name' => 'Faculty of Information Technology',
                'short_name' => 'Information Technology',
                'image' => '/images/about/fac-science.png',
                'description' => 'Focuses on software development, data systems, network infrastructure, and emerging digital technologies for modern industry needs.',
                'is_active' => true,
            ],
            [
                'slug' => 'science',
                'name' => 'Faculty of Science',
                'short_name' => 'Science',
                'image' => '/images/news-3.png',
                'description' => 'Advances scientific inquiry across mathematics, physics, chemistry, biology, and environmental studies through theory and laboratory research.',
                'is_active' => true,
            ],
            [
                'slug' => 'education',
                'name' => 'Faculty of Education',
                'short_name' => 'Education',
                'image' => '/images/about/fac-education.png',
                'description' => 'Develops educators, curriculum specialists, and academic leaders committed to strengthening teaching quality and lifelong learning.',
                'is_active' => true,
            ],
            [
                'slug' => 'social-sciences',
                'name' => 'Faculty of Social Sciences and Humanities',
                'short_name' => 'Social Sciences & Humanities',
                'image' => '/images/about/fac-arts.png',
                'description' => 'Explores human society, culture, history, languages, public policy, and community development within national and global contexts.',
                'is_active' => true,
            ],
            [
                'slug' => 'business',
                'name' => 'Faculty of Business and Economics',
                'short_name' => 'Business & Economics',
                'image' => '/images/about/fac-business.png',
                'description' => 'Equips students with analytical, managerial, financial, and entrepreneurial capabilities for private and public sector leadership.',
                'is_active' => true,
            ],
        ];

        foreach ($faculties as $faculty) {
            Faculty::updateOrCreate(
                ['slug' => $faculty['slug']],
                $faculty
            );
        }
    }
}
