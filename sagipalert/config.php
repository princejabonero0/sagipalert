<?php
// SagipAlert configuration. Edit these values to match your MySQL/MariaDB setup.
return [
    'db_host' => '127.0.0.1',
    'db_name' => 'sagipalert',
    'db_user' => 'root',
    'db_pass' => '',
    'app_name' => 'SagipAlert',
    'timezone' => 'Asia/Manila',
    'session_lifetime' => 1800,
    'max_upload_bytes' => 5 * 1024 * 1024, // 5 MB per file
    'allowed_ext' => ['jpg', 'jpeg', 'png', 'pdf'],
    'barangays' => [
        'Calajo-an', 'Camp 7', 'Camp 8', 'Cuanos', 'Guindaruhan', 'Linao', 'Lipata',
        'Naga', 'Pakigne', 'Poblacion Ward I', 'Poblacion Ward II', 'Poblacion Ward III',
        'Poblacion Ward IV', 'Sacsac', 'Tungkil', 'Tulay', 'Vito', 'Cadulawan', 'Tubod',
    ],
    'incident_types' => [
        'Fire', 'Vehicular Accident', 'Medical Emergency', 'Flood', 'Landslide', 'Earthquake',
        'Crime / Public Safety', 'Drowning', 'Missing Person', 'Structural Collapse',
        'Electrical Hazard', 'Utility Emergency', 'Violence', 'Other',
    ],
];
