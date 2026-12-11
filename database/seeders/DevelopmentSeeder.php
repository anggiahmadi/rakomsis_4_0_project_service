<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Seeder;

class DevelopmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('project_templates')->insert([
            'tenant_id' => 1,
            'code' => 'PROJECT_TEMPLATE_HALAL',
            'name' => 'Halal Project Template',
            'desc' => 'Description for Halal Project Template',
        ]);

        DB::table('project_template_steps')->insert([
            [
                'tenant_id' => 1,
                'project_template_id' => 1,
                'name' => 'Kelengkapan Dokumen',
                'desc' => 'Melengkapi data kelengkapan dokumen',
                'order_no' => 1,
                'term' => 'day',
                'estimation_time_in_term' => 30,
            ],
            [
                'tenant_id' => 1,
                'project_template_id' => 1,
                'name' => 'Submit Dokumen Aplikasi Si Halal',
                'desc' => 'Mengajukan dokumen aplikasi Si Halal',
                'order_no' => 2,
                'term' => 'day',
                'estimation_time_in_term' => 1,
            ],
            [
                'tenant_id' => 1,
                'project_template_id' => 1,
                'name' => 'Verifikasi BPJPH',
                'desc' => 'Memverifikasi dari pihak BPJPH',
                'order_no' => 3,
                'term' => 'day',
                'estimation_time_in_term' => 10,
            ],
            [
                'tenant_id' => 1,
                'project_template_id' => 1,
                'name' => 'LPH Terbitkan Invoice',
                'desc' => 'LPH menerbitkan invoice kepada pengelola',
                'order_no' => 4,
                'term' => 'day',
                'estimation_time_in_term' => 5
            ],
            [
                'tenant_id' => 1,
                'project_template_id' => 1,
                'name' => 'Jadwal Audit',
                'desc' => 'Melakukan audit dengan LHA',
                'order_no' => 5,
                'term' => 'day',
                'estimation_time_in_term' => 2
            ],
            [
                'tenant_id' => 1,
                'project_template_id' => 1,
                'name' => 'Sidang Fatwa MUI',
                'desc' => 'Melakukan sidang fatwa oleh MUI',
                'order_no' => 6,
                'term' => 'day',
                'estimation_time_in_term' => 5
            ],
            [
                'tenant_id' => 1,
                'project_template_id' => 1,
                'name' => 'Penerbitan Sertifikat Halal (SH)',
                'desc' => 'Jadwal penerbitan sertifikat halal oleh BPJPH',
                'order_no' => 7,
                'term' => 'day',
                'estimation_time_in_term' => 5
            ]
        ]);

        DB::table('form_project_step_template')->insert([
            [
                'project_template_step_id' => 1,
                'form_template_id' => 1
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 2
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 3
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 4
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 5
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 6
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 7
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 8
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 9
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 10
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 11
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 12
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 13
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 14
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 15
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 16
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 17
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 18
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 19
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 20
            ],
            [
                'project_template_step_id' => 1,
                'form_template_id' => 21
            ],
            [
                'project_template_step_id' => 2,
                'form_template_id' => 22
            ],
            [
                'project_template_step_id' => 3,
                'form_template_id' => 23
            ],
            [
                'project_template_step_id' => 4,
                'form_template_id' => 24
            ],
            [
                'project_template_step_id' => 5,
                'form_template_id' => 25
            ],
            [
                'project_template_step_id' => 6,
                'form_template_id' => 26
            ],
            [
                'project_template_step_id' => 7,
                'form_template_id' => 27
            ]
        ]);
    }
}
