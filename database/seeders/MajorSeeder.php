<?php

namespace Database\Seeders;

use App\Models\Faculty;
use App\Models\Major;
use Illuminate\Database\Seeder;

class MajorSeeder extends Seeder
{
    /**
     * Seed the default academic majors.
     */
    public function run(): void
    {
        $faculties = Faculty::pluck('id', 'slug');

        $majors = [
            [
                'faculty_slug' => 'engineering',
                'slug' => 'prog-civil-eng',
                'name' => 'Bachelor of Engineering in Civil & Infrastructure Systems',
                'degree_level' => "Bachelor's Degree",
                'study_modes' => ['Morning', 'Evening'],
                'admission_requirements' => [
                    'Recognized High School Diploma (BacII) or equivalent qualification.',
                    'Satisfactory score in Mathematics and Physics entrance assessments.',
                    'Completed online admission application and required identity documents.',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'it',
                'slug' => 'prog-software-it',
                'name' => 'Bachelor of Information Technology in Software Development',
                'degree_level' => "Bachelor's Degree",
                'study_modes' => ['Morning', 'Evening', 'Night'],
                'admission_requirements' => [
                    'High School Diploma (BacII) or equivalent qualification.',
                    'Pass in university entrance assessment for Computing / Science track.',
                    'Submission of official transcripts and national identification.',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'science',
                'slug' => 'prog-applied-science',
                'name' => 'Bachelor of Science in Applied Mathematics & Data Science',
                'degree_level' => "Bachelor's Degree",
                'study_modes' => ['Morning'],
                'admission_requirements' => [
                    'High School Diploma (BacII) with strong background in Mathematics.',
                    'Completion of Faculty of Science entrance examination.',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'education',
                'slug' => 'prog-edu-leadership',
                'name' => 'Master of Education in Curriculum & Instructional Leadership',
                'degree_level' => "Master's Degree",
                'study_modes' => ['Evening', 'Night'],
                'admission_requirements' => [
                    "Recognized Bachelor's degree in Education or a related field.",
                    'Minimum teaching or educational administration experience (if applicable).',
                    'Entrance interview and academic writing assessment.',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'social-sciences',
                'slug' => 'prog-social-policy',
                'name' => 'Bachelor of Arts in Social Sciences & Development Studies',
                'degree_level' => "Bachelor's Degree",
                'study_modes' => ['Morning', 'Night'],
                'admission_requirements' => [
                    'High School Diploma (BacII) or equivalent qualification.',
                    'Social Sciences track entrance examination.',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'business',
                'slug' => 'prog-business-fin',
                'name' => 'Bachelor of Business Administration in Finance & Management',
                'degree_level' => "Bachelor's Degree",
                'study_modes' => ['Morning', 'Evening', 'Night'],
                'admission_requirements' => [
                    'High School Diploma (BacII) or equivalent qualification.',
                    'Completion of university admission registration and document verification.',
                ],
                'is_active' => true,
            ],
        ];

        foreach ($majors as $majorData) {
            $facultyId = $faculties[$majorData['faculty_slug']] ?? null;
            if (! $facultyId) {
                continue;
            }

            unset($majorData['faculty_slug']);
            $majorData['faculty_id'] = $facultyId;

            Major::updateOrCreate(
                ['slug' => $majorData['slug']],
                $majorData
            );
        }
    }
}
