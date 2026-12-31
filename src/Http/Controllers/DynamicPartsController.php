<?php

namespace MauricioDulce\PeakCache\Http\Controllers;

use CraftCms\Cms\Http\ResponseHeaders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use MauricioDulce\PeakCache\View\DynamicParts;

class DynamicPartsController
{
    public function token(Request $request): JsonResponse
    {
        return $this->answer(['token' => $request->session()->token()]);
    }

    public function include(Request $request): JsonResponse
    {
        /** @var view-string $view */
        [$view, $data] = DynamicParts::read($request->string('part')->toString()) ?? abort(400);

        return $this->answer(['html' => View::make($view, $data)->render()]);
    }

    /** @param array<string, string> $data */
    private function answer(array $data): JsonResponse
    {
        $response = new JsonResponse($data);
        ResponseHeaders::preventCaching($response);

        return $response;
    }
}
