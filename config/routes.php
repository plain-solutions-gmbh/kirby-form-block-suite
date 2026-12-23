<?php

use Kirby\Cms\Response;
use Kirby\Toolkit\Str;
use Plain\Formblock\Request;

$isPanelUser = static function (): bool {
    $user = kirby()->user();
    return $user !== null && $user->role()->permissions()->for('access', 'panel') === true;
};

return [ 
    [
        'pattern' => 'form/validator',
        'method' => "POST",
        'action'  => function () use ($isPanelUser) {

            $fatal = static fn () => json_encode([
                'state'             => "fatal",
                'error_message'     => t('form.block.message.fatal_message'),
                'success_message'   => "",
                'redirect'          => "",
                'fields'            => [],
            ]);

            $id      = get('id');
            $page_id = get('page');

            if (is_string($id) === false || $id === '' || is_string($page_id) === false) {
                return $fatal();
            }

            //Get Page
            $page = site()->index(true)->find($page_id);

            if ($page === null) {
                return $fatal();
            }

            // Don't render unpublished pages (or their children) for guests
            if ($page->parents()->add($page)->filterBy('isDraft', true)->count() > 0 && $isPanelUser() === false) {
                return $fatal();
            }

            site()->visit($page, get('lang'));
            $rendered_page = page()->render();

            // Quote the id, it must not be able to change the expression
            $id = preg_quote($id, '/');
            preg_match('/\<\!--\[Startvalidation:' . $id . '\]--\>(.*?)\<\!--\[Endvalidation\]--\>/s', $rendered_page, $out);

            if (empty($out)) {
                return $fatal();
            }

            return end($out);
            
        }
    ],
    [
        'pattern' => 'form/download/(:all)',
        'action' => function ($params) use ($isPanelUser) {

            // Submissions are private: require a logged in Panel user.
            // The CSRF token alone is no proof of identity, guests get one too.
            if ($isPanelUser() === false) {
                return go('error');
            }

            [$csrf, $page_id, $form_id, $filename] = Str::split($params, '/');
            
            $page_id = str_replace('__DS__', '/', $page_id);

            if (csrf($csrf) === false) {
                return go('error');
            }

            $formRequest = new Request(compact('page_id', 'form_id'));
            $csv = $formRequest->download();

            if ($csv === null) {
                return null;
            }

            // Return a Response object, otherwise Kirby overrides the
            // content type with text/html when sending a string
            return new Response($csv, 'text/csv', 200, [
                'Content-Disposition' => 'attachment; filename="' . $filename . '"'
            ]);
            
        }
    ]
];