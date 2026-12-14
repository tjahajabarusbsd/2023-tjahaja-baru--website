<?php

namespace App\Http\Requests\Community;

use App\Http\Requests\BaseRequest;

/**
 * Gabung klub. Satu-satunya isian adalah centang syarat & ketentuan,
 * sesuai sheet "Gabung" di Draft (klub tidak meminta bukti transfer —
 * iuran bulanan dibayar langsung ke rekening klub).
 */
class JoinClubRequest extends BaseRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'agree_terms' => ['accepted'],
        ];
    }

    public function messages()
    {
        return [
            'agree_terms.accepted' => 'Centang persetujuan syarat dan ketentuan dulu.',
        ];
    }
}
