<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE `sawopt_analyses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `id_parcela` bigint(20) unsigned DEFAULT NULL,
  `id_especie` bigint(20) unsigned DEFAULT NULL,
  `original_image_path` varchar(255) DEFAULT NULL,
  `face_a_image_path` varchar(255) DEFAULT NULL,
  `face_b_image_path` varchar(255) DEFAULT NULL,
  `species` varchar(30) DEFAULT NULL,
  `reference_species` varchar(30) DEFAULT NULL,
  `predicted_species` varchar(30) DEFAULT NULL,
  `species_confidence` decimal(5,2) DEFAULT NULL,
  `log_length_m` decimal(8,2) NOT NULL,
  `reference_measurement` decimal(8,2) DEFAULT NULL,
  `reference_unit` varchar(10) DEFAULT NULL,
  `calibration_method` varchar(30) NOT NULL DEFAULT 'aruco',
  `analysis_mode` varchar(20) NOT NULL DEFAULT 'truck',
  `observations` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'pending',
  `estimated_diameter_cm` decimal(8,2) DEFAULT NULL,
  `estimated_area_cm2` decimal(10,2) DEFAULT NULL,
  `estimated_perimeter_cm` decimal(10,2) DEFAULT NULL,
  `major_axis_cm` decimal(8,2) DEFAULT NULL,
  `minor_axis_cm` decimal(8,2) DEFAULT NULL,
  `circularity` decimal(5,3) DEFAULT NULL,
  `ovalness` decimal(5,3) DEFAULT NULL,
  `estimated_volume_m3` decimal(10,4) DEFAULT NULL,
  `recommended_product` varchar(50) DEFAULT NULL,
  `model_confidence` decimal(5,2) DEFAULT NULL,
  `recovery_percentage` decimal(5,2) DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT 0,
  `processed_at` timestamp NULL DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `result_payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`result_payload`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `reference_point_a_x` decimal(10,8) DEFAULT NULL,
  `reference_point_a_y` decimal(10,8) DEFAULT NULL,
  `reference_point_b_x` decimal(10,8) DEFAULT NULL,
  `reference_point_b_y` decimal(10,8) DEFAULT NULL,
  `reference_pixel_distance` decimal(12,4) DEFAULT NULL,
  CONSTRAINT `sawopt_analyses_species_fk` FOREIGN KEY (`id_especie`) REFERENCES `especies` (`id_especie`) ON DELETE RESTRICT,
  PRIMARY KEY (`id`),
  KEY `sawopt_analyses_user_id_status_index` (`user_id`,`status`),
  KEY `sawopt_analyses_created_at_index` (`created_at`),
  KEY `sawopt_analyses_species_index` (`species`),
  KEY `sawopt_analyses_status_index` (`status`),
  KEY `sawopt_analyses_is_demo_index` (`is_demo`),
  KEY `sawopt_analyses_id_parcela_foreign` (`id_parcela`),
  KEY `sawopt_analyses_user_id_id_parcela_created_at_index` (`user_id`,`id_parcela`,`created_at`),
  CONSTRAINT `sawopt_analyses_id_parcela_foreign` FOREIGN KEY (`id_parcela`) REFERENCES `parcelas` (`id_parcela`) ON DELETE RESTRICT,
  CONSTRAINT `sawopt_analyses_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Conserva los análisis y revierte el código sin borrar datos.');
    }
};
