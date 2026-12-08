<?php

namespace App\Sawopt\Http\Requests\User;

use App\Sawopt\Enums\WoodSpecies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAnalysisRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (!$this->filled('calibration_method')) {
            $this->merge(['calibration_method' => 'visual']);
        }

        if (!$this->filled('analysis_mode')) {
            $this->merge(['analysis_mode' => 'truck']);
        }

        // La referencia de carrocería pertenece exclusivamente al cargamento.
        // El modo individual detecta ArUco automáticamente cuando existe y no
        // debe aceptar coordenadas residuales del formulario de camión.
        if ($this->input('analysis_mode') === 'individual') {
            $this->merge([
                'calibration_method' => 'visual',
                'reference_measurement' => null,
                'reference_unit' => null,
                'reference_point_a_x' => null,
                'reference_point_a_y' => null,
                'reference_point_b_x' => null,
                'reference_point_b_y' => null,
            ]);
        }
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('calibration_method') !== 'two_point') {
                return;
            }

            $coordinates = [
                $this->input('reference_point_a_x'),
                $this->input('reference_point_a_y'),
                $this->input('reference_point_b_x'),
                $this->input('reference_point_b_y'),
            ];

            if (! collect($coordinates)->every(fn (mixed $value): bool => is_numeric($value))) {
                return;
            }

            $distance = hypot(
                (float) $coordinates[2] - (float) $coordinates[0],
                (float) $coordinates[3] - (float) $coordinates[1],
            );

            if ($distance <= 0.000001) {
                $validator->errors()->add(
                    'reference_point_b_x',
                    'El punto final debe ser distinto del punto inicial.',
                );
            }
        });
    }

    public function rules(): array
    {
        return [
            'parcel_id' => [
                'required',
                Rule::exists('parcelas', 'id_parcela'),
            ],
            'id_especie' => ['nullable', 'integer', Rule::exists('especies', 'id_especie')],
            'face_a_image' => [
                'required',
                'file',
                'image',
                'mimetypes:image/jpeg,image/png',
                'max:10240',
            ],

            'face_b_image' => [
                'nullable',
                'required_if:analysis_mode,individual',
                'file',
                'image',
                'mimetypes:image/jpeg,image/png',
                'max:10240',
            ],

            'reference_species' => [
                'required',
                Rule::enum(WoodSpecies::class),
            ],

            'log_length_m' => [
                'required',
                'numeric',
                'gt:0',
                'max:999999.99',
            ],

            'analysis_mode' => [
                'required',
                Rule::in(['truck', 'individual']),
            ],

            'calibration_method' => [
                'required',
                Rule::in(['visual', 'two_point']),
            ],

            'reference_target' => ['nullable', Rule::in(['body', 'tire'])],
            'reference_measurement' => [
                'nullable',
                'required_if:calibration_method,two_point',
                'numeric',
                'gt:0',
                'max:999999.99',
            ],

            'reference_unit' => [
                'nullable',
                'required_if:calibration_method,two_point',
                Rule::in(['m', 'cm', 'mm']),
            ],

            'reference_point_a_x' => $this->pointRules(),
            'reference_point_a_y' => $this->pointRules(),
            'reference_point_b_x' => $this->pointRules(),
            'reference_point_b_y' => $this->pointRules(),

            'observations' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'parcel_id.required' => 'Selecciona la parcela a la que pertenece el análisis.',
            'parcel_id.exists' => 'La parcela seleccionada no es válida.',
            'face_a_image.required' =>
                'La fotografia de la cara menor de la troza es obligatoria.',

            'face_a_image.image' =>
                'El archivo de la cara menor debe ser una imagen valida.',

            'face_a_image.mimetypes' =>
                'La fotografia debe ser JPG, JPEG o PNG.',

            'face_a_image.max' =>
                'La fotografia no debe superar 10 MB.',

            'face_b_image.required_if' =>
                'La fotografía de la cara B es obligatoria para calcular Smalian.',

            'face_b_image.image' =>
                'El archivo de la cara B debe ser una imagen válida.',

            'face_b_image.mimetypes' =>
                'La fotografía de la cara B debe ser JPG, JPEG o PNG.',

            'face_b_image.max' =>
                'La fotografía de la cara B no debe superar 10 MB.',

            'reference_species.required' =>
                'Selecciona la especie de referencia.',

            'reference_species.Illuminate\\Validation\\Rules\\Enum' =>
                'Selecciona una especie valida.',

            'log_length_m.required' =>
                'La longitud de la troza es obligatoria.',

            'log_length_m.numeric' =>
                'La longitud debe ser numerica.',

            'log_length_m.gt' =>
                'La longitud debe ser mayor que cero.',

            'calibration_method.required' =>
                'Selecciona un método de calibración.',

            'reference_measurement.required_if' =>
                'Indica la distancia real entre los dos puntos.',

            'reference_measurement.gt' =>
                'La distancia de referencia debe ser mayor que cero.',

            'reference_unit.required_if' =>
                'Selecciona la unidad de la distancia de referencia.',

            'reference_point_a_x.required_if' =>
                'Marca el primer punto de la referencia en la fotografía.',

            'reference_point_b_x.required_if' =>
                'Marca el segundo punto de la referencia en la fotografía.',

            'observations.max' =>
                'Las observaciones no deben superar 1000 caracteres.',

            'notes.max' =>
                'Las notas no deben superar 2000 caracteres.',
        ];
    }

    private function pointRules(): array
    {
        return [
            'nullable',
            'required_if:calibration_method,two_point',
            'numeric',
            'between:0,1',
        ];
    }
}
