<?php

namespace App\Http\Controllers;

use App\Services\PublicComparisonResolver;
use App\Services\ReaderErrorReporter;
use App\Services\PublicUrls;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class PublicReaderReportController extends Controller
{
    public function __invoke(Request $request, PublicComparisonResolver $resolver, ReaderErrorReporter $reporter,
        string $author, string $work, string $comparison)
    {
        abort_if(strlen($request->getContent()) > 32768, 413);
        $resolved = $resolver->resolve($author, $work, $comparison);
        abort_if($resolved === null, 404);
        $reader = PublicUrls::reader($resolved->href);
        $action = PublicUrls::report($resolved->href);
        $values = ['side' => 'source', 'page' => '', 'passage' => '', 'description' => '', 'email' => '', 'website' => ''];
        $errors = [];
        $status = 200;
        $completed = $request->session()->get('reader_report_completed') === $action;
        if ($completed) $request->session()->forget('reader_report_completed');
        $forms = $request->session()->get('reader_report_forms', []);
        if ($request->isMethod('post')) {
            $completed = false;
            foreach ($values as $key => $default) $values[$key] = is_string($request->input($key)) ? $request->input($key) : $default;
            $token = $request->input('form_token');
            abort_unless(is_string($token) && isset($forms[$token]) && $forms[$token]['path'] === $action, 419);
            if ($forms[$token]['used']) return $this->complete($request, $action);
            // Use the socket peer, not caller-supplied forwarding headers. The
            // local relay is shared; production ingress/rate policy is unqualified.
            $key = 'reader-report:'.hash('sha256', (string) $request->server('REMOTE_ADDR'));
            $validator = Validator::make($request->only(array_keys($values)), [
                'side' => ['required', 'string', 'in:source,target'],
                'page' => ['required', 'string', 'max:120'],
                'description' => ['required', 'string', 'min:10', 'max:5000'],
                'passage' => ['nullable', 'string', 'max:3000'],
                'email' => ['required', 'string', 'email:rfc', 'max:254', 'not_regex:/[\r\n]/'],
                'website' => ['nullable', 'string', 'max:0'],
            ], [
                'required' => 'Ce champ est obligatoire.', 'string' => 'Saisissez du texte.',
                'side.in' => 'Choisissez le texte source ou cible.', 'email.email' => 'Indiquez une adresse email valide.',
                'email.not_regex' => 'Indiquez une adresse email valide.',
                'max' => 'Ce champ dépasse la longueur autorisée (:max caractères).',
                'min' => 'Décrivez le problème en au moins :min caractères.',
            ]);
            if ($validator->fails()) { $errors = $validator->errors()->toArray(); $status = 422; }
            elseif (RateLimiter::tooManyAttempts($key, 5)) {
                $errors['_form'] = ['Trop de tentatives. Réessayez dans une heure.']; $status = 429;
            } else {
                RateLimiter::hit($key, 3600);
                try {
                    $reporter->capture([
                        'author' => $resolved->author['name'], 'work' => $resolved->work['title'],
                        'comparison' => $resolved->comparison['number'],
                        'comparison_id' => $resolved->comparison['id'],
                        'source' => $resolved->source['name'], 'target' => $resolved->target['name'],
                        'reader_path' => $reader, 'canonical_path' => $resolved->href,
                        ...array_intersect_key($values, array_flip(['side', 'page', 'passage', 'description', 'email'])),
                    ]);
                    $forms[$token]['used'] = true;
                    $request->session()->put('reader_report_forms', $forms);
                    return $this->complete($request, $action);
                } catch (\Throwable) {
                    // Do not log reporter payloads or transport exceptions containing them.
                    $errors['_form'] = ['Le signalement n’a pas pu être traité. Vos champs sont conservés ci-dessous ; réessayez plus tard.'];
                    $status = 503;
                }
            }
        } else {
            foreach (['side', 'page'] as $key) if (is_string($request->query($key))) $values[$key] = mb_substr($request->query($key), 0, 120);
            if (! in_array($values['side'], ['source', 'target'], true)) $values['side'] = 'source';
            $token = bin2hex(random_bytes(32));
            $forms[$token] = ['path' => $action, 'used' => false];
            $request->session()->put('reader_report_forms', array_slice($forms, -10, null, true));
        }
        $response = response()->view('public.reader-report', compact('resolved', 'reader', 'action', 'values', 'errors', 'token', 'completed'), $status);
        return $this->headers($response);
    }

    private function complete(Request $request, string $action)
    {
        $request->session()->flash('reader_report_completed', $action);
        return $this->headers(redirect($action, 303));
    }

    private function headers($response)
    {
        return $response->withHeaders([
            'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Security-Policy' => "default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'",
        ]);
    }
}
