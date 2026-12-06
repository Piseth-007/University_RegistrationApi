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
                'study_mode' => 'Full-Time',
                'duration' => '4 Years / 8 Semesters',
                'degree_awarded' => 'Bachelor of Engineering (B.Eng.)',
                'summary' => 'Covers structural analysis, construction management, materials testing, and sustainable infrastructure design.',
                'introduction' => 'Students gain a balanced foundation in engineering mathematics, structural mechanics, and hands-on laboratory testing to design resilient public and commercial infrastructure.',
                'learning_objectives' => [
                    'Apply fundamental engineering principles to analyze and design safe infrastructure systems.',
                    'Conduct materials and geotechnical laboratory investigations using standard protocols.',
                    'Manage engineering projects with attention to safety, sustainability, and professional ethics.',
                ],
                'curriculum' => [
                    [
                        'stage' => 'Year 1 — Foundation Studies',
                        'focus' => 'Engineering Mathematics, General Physics, Technical Drawing, and Academic Communication.',
                    ],
                    [
                        'stage' => 'Year 2 — Core Engineering',
                        'focus' => 'Mechanics of Materials, Fluid Mechanics, Surveying, and Structural Analysis.',
                    ],
                    [
                        'stage' => 'Year 3 — Applied Design & Labs',
                        'focus' => 'Reinforced Concrete Design, Geotechnical Engineering, Transportation Systems, and Field Practicum.',
                    ],
                    [
                        'stage' => 'Year 4 — Capstone & Internship',
                        'focus' => 'Senior Engineering Design Project, Construction Management, and Industry Internship.',
                    ],
                ],
                'admission_requirements' => [
                    'Recognized High School Diploma (BacII) or equivalent qualification.',
                    'Satisfactory score in Mathematics and Physics entrance assessments.',
                    'Completed online admission application and required identity documents.',
                ],
                'career_opportunities' => [
                    'Civil & Structural Design Engineer',
                    'Construction Project Coordinator',
                    'Infrastructure Planning & Quality Assurance Specialist',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'it',
                'slug' => 'prog-software-it',
                'name' => 'Bachelor of Information Technology in Software Development',
                'degree_level' => "Bachelor's Degree",
                'study_mode' => 'Full-Time',
                'duration' => '4 Years / 8 Semesters',
                'degree_awarded' => 'Bachelor of Information Technology (B.IT.)',
                'summary' => 'Focuses on programming fundamentals, web and mobile engineering, database architecture, and cloud systems.',
                'introduction' => 'Combines algorithmic thinking with practical software engineering studio projects to prepare graduates for full-stack and enterprise development roles.',
                'learning_objectives' => [
                    'Design, build, and test scalable web, mobile, and enterprise software applications.',
                    'Architect relational and distributed databases with strong security practices.',
                    'Collaborate effectively in agile software development teams.',
                ],
                'curriculum' => [
                    [
                        'stage' => 'Year 1 — Computing Foundations',
                        'focus' => 'Programming Fundamentals, Discrete Mathematics, Computer Architecture, and Digital Logic.',
                    ],
                    [
                        'stage' => 'Year 2 — Software & Data Structures',
                        'focus' => 'Data Structures & Algorithms, Object-Oriented Programming, Database Systems, and Computer Networks.',
                    ],
                    [
                        'stage' => 'Year 3 — Full-Stack & Systems Engineering',
                        'focus' => 'Web Application Architecture, Mobile Computing, Cybersecurity Principles, and Software Quality Assurance.',
                    ],
                    [
                        'stage' => 'Year 4 — Capstone & Industry Placement',
                        'focus' => 'Cloud DevOps, Senior Software Capstone Project, and Professional IT Internship.',
                    ],
                ],
                'admission_requirements' => [
                    'High School Diploma (BacII) or equivalent qualification.',
                    'Pass in university entrance assessment for Computing / Science track.',
                    'Submission of official transcripts and national identification.',
                ],
                'career_opportunities' => [
                    'Full-Stack Software Developer',
                    'Systems & Database Administrator',
                    'Quality Assurance & DevOps Engineer',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'science',
                'slug' => 'prog-applied-science',
                'name' => 'Bachelor of Science in Applied Mathematics & Data Science',
                'degree_level' => "Bachelor's Degree",
                'study_mode' => 'Full-Time',
                'duration' => '4 Years / 8 Semesters',
                'degree_awarded' => 'Bachelor of Science (B.Sc.)',
                'summary' => 'Integrates mathematical modeling, statistical inference, scientific computing, and quantitative research methods.',
                'introduction' => 'Provides rigorous quantitative and laboratory training for students pursuing scientific research, analytics, or graduate studies.',
                'learning_objectives' => [
                    'Formulate mathematical and statistical models for complex real-world problems.',
                    'Utilize scientific computing tools for data analysis and simulation.',
                    'Communicate quantitative findings clearly in academic and professional settings.',
                ],
                'curriculum' => [
                    [
                        'stage' => 'Year 1 — Core Sciences',
                        'focus' => 'Calculus, Linear Algebra, General Science Foundations, and Introduction to Programming.',
                    ],
                    [
                        'stage' => 'Year 2 — Probability & Analysis',
                        'focus' => 'Differential Equations, Probability Theory, Statistical Methods, and Numerical Analysis.',
                    ],
                    [
                        'stage' => 'Year 3 — Modeling & Computation',
                        'focus' => 'Mathematical Modeling, Optimization, Statistical Learning, and Research Seminar.',
                    ],
                    [
                        'stage' => 'Year 4 — Senior Thesis',
                        'focus' => 'Advanced Quantitative Electives and Undergraduate Research Dissertation.',
                    ],
                ],
                'admission_requirements' => [
                    'High School Diploma (BacII) with strong background in Mathematics.',
                    'Completion of Faculty of Science entrance examination.',
                ],
                'career_opportunities' => [
                    'Quantitative & Data Analyst',
                    'Scientific Research Associate',
                    'Actuarial & Statistical Officer',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'education',
                'slug' => 'prog-edu-leadership',
                'name' => 'Master of Education in Curriculum & Instructional Leadership',
                'degree_level' => "Master's Degree",
                'study_mode' => 'Part-Time / Weekend',
                'duration' => '2 Years / 4 Semesters',
                'degree_awarded' => 'Master of Education (M.Ed.)',
                'summary' => 'Designed for teachers and educational administrators seeking advanced pedagogical and leadership training.',
                'introduction' => 'Structured for practicing educators and school leaders to strengthen curriculum design, instructional quality, and educational policy implementation.',
                'learning_objectives' => [
                    'Evaluate and design modern curriculum frameworks aligned with national standards.',
                    'Lead instructional improvement and educational assessment initiatives.',
                    'Conduct applied educational research within schools and higher education institutions.',
                ],
                'curriculum' => [
                    [
                        'stage' => 'Term 1–2 — Core Pedagogy & Research',
                        'focus' => 'Curriculum Theory, Educational Research Methodology, and Assessment Design.',
                    ],
                    [
                        'stage' => 'Term 3–4 — Leadership & Thesis',
                        'focus' => 'Educational Administration, Policy Analysis, and Master’s Research Thesis.',
                    ],
                ],
                'admission_requirements' => [
                    "Recognized Bachelor's degree in Education or a related field.",
                    'Minimum teaching or educational administration experience (if applicable).',
                    'Entrance interview and academic writing assessment.',
                ],
                'career_opportunities' => [
                    'Curriculum Development Specialist',
                    'School Principal / Academic Director',
                    'Educational Policy Researcher',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'social-sciences',
                'slug' => 'prog-social-policy',
                'name' => 'Bachelor of Arts in Social Sciences & Development Studies',
                'degree_level' => "Bachelor's Degree",
                'study_mode' => 'Full-Time',
                'duration' => '4 Years / 8 Semesters',
                'degree_awarded' => 'Bachelor of Arts (B.A.)',
                'summary' => 'Examines social research methods, public policy, community development, and regional socio-economic change.',
                'introduction' => 'Combines classroom seminars with community fieldwork to prepare graduates for public policy, NGO, and regional development careers.',
                'learning_objectives' => [
                    'Analyze social, cultural, and economic development challenges in Cambodia and ASEAN.',
                    'Design and conduct qualitative and quantitative social field research.',
                    'Contribute to community development programs and public policy dialogue.',
                ],
                'curriculum' => [
                    [
                        'stage' => 'Year 1 — Foundation Humanities',
                        'focus' => 'Introduction to Sociology, Cambodian History & Culture, Academic Writing, and Foreign Language.',
                    ],
                    [
                        'stage' => 'Year 2 — Social Theory & Methods',
                        'focus' => 'Qualitative & Quantitative Research Methods, Development Economics, and Human Geography.',
                    ],
                    [
                        'stage' => 'Year 3 — Policy & Fieldwork',
                        'focus' => 'Public Policy Analysis, Sustainable Community Development, and Field Practicum.',
                    ],
                    [
                        'stage' => 'Year 4 — Research Report',
                        'focus' => 'Senior Field Research Project and Specialized Development Seminars.',
                    ],
                ],
                'admission_requirements' => [
                    'High School Diploma (BacII) or equivalent qualification.',
                    'Social Sciences track entrance examination.',
                ],
                'career_opportunities' => [
                    'Community Development & NGO Program Officer',
                    'Social Research & Policy Analyst',
                    'Public Administration & Civil Service Specialist',
                ],
                'is_active' => true,
            ],
            [
                'faculty_slug' => 'business',
                'slug' => 'prog-business-fin',
                'name' => 'Bachelor of Business Administration in Finance & Management',
                'degree_level' => "Bachelor's Degree",
                'study_mode' => 'Evening',
                'duration' => '4 Years / 8 Semesters',
                'degree_awarded' => 'Bachelor of Business Administration (B.B.A.)',
                'summary' => 'Covers corporate finance, accounting principles, organizational strategy, and economic analysis.',
                'introduction' => 'Available in flexible full-time and evening schedules to equip students with practical financial analysis and organizational management skills.',
                'learning_objectives' => [
                    'Interpret financial statements and apply corporate finance principles to business decisions.',
                    'Develop strategic management and marketing plans for growing enterprises.',
                    'Understand macroeconomic and regulatory environments in Cambodia and the region.',
                ],
                'curriculum' => [
                    [
                        'stage' => 'Year 1 — Business Foundations',
                        'focus' => 'Principles of Management, Microeconomics, Financial Accounting I, and Business Mathematics.',
                    ],
                    [
                        'stage' => 'Year 2 — Core Economics & Finance',
                        'focus' => 'Macroeconomics, Managerial Accounting, Corporate Finance, and Business Law.',
                    ],
                    [
                        'stage' => 'Year 3 — Strategy & Operations',
                        'focus' => 'Investment Analysis, Marketing Management, Operations Management, and Research Methods.',
                    ],
                    [
                        'stage' => 'Year 4 — Business Capstone',
                        'focus' => 'Strategic Management, Entrepreneurship Practicum, and Industry Internship.',
                    ],
                ],
                'admission_requirements' => [
                    'High School Diploma (BacII) or equivalent qualification.',
                    'Completion of university admission registration and document verification.',
                ],
                'career_opportunities' => [
                    'Financial & Banking Analyst',
                    'Business Operations & Project Manager',
                    'Accounting & Audit Associate',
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
