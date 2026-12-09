<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class PhotoController extends Controller
{
    public function show(int $id)
    {
        $row = DB::table('place_image_data')->where('place_image_id', $id)->first();
        abort_if(! $row, 404);

        return response(base64_decode($row->data), 200, [
            'Content-Type' => $row->mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}