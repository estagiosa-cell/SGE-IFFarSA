<?php

namespace App\Models;

use App\Traits\Searchable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Model que representa um tipo de estágio.
 *
 * Define as características de cada modalidade de estágio disponível
 * em um curso, incluindo carga horária e critérios de avaliação.
 */
class InternshipType extends Model
{
    use Searchable;
    use SoftDeletes;

    /**
     * Os atributos que podem ser atribuídos em massa.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'required_hours',
        'safety_margin_days',
        'weight',
        'report_weight',
        'presentation_weight',
        'course_id',
        'great_value',
        'very_good_value',
        'good_value',
        'satisfactory_value',
        'unsatisfactory_value',
    ];

    /**
     * Os atributos que devem ser convertidos para tipos nativos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'safety_margin_days' => 'integer',
        'weight' => 'integer',
        'report_weight' => 'integer',
        'presentation_weight' => 'integer',
    ];

    /**
     * Relacionamento: retorna o curso ao qual este tipo de estágio pertence.
     *
     * @return BelongsTo
     */
    public function course()
    {
        return $this->belongsTo(Course::class);
    }
}
