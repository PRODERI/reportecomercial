<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una credencial de fuente de datos guardada desde la UI, que pisa el valor
 * equivalente de `.env`/config/services.php (ver `App\Support\SourceCredentials`).
 *
 * El valor se guarda cifrado con APP_KEY (cast `encrypted`): quien lea la
 * tabla directamente —un backup de MySQL, por ejemplo— no ve el token. La
 * contrapartida es que si se rota APP_KEY, estos valores dejan de poder
 * descifrarse y hay que volver a pegarlos en /configuracion/credenciales;
 * los de `.env` siguen funcionando como respaldo.
 */
class SourceCredential extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];

    protected $casts = [
        'value' => 'encrypted',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
