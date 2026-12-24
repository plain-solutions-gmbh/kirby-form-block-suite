<?php

namespace Plain\Formblock;

/**
 * @package   Kirby Form Block Suite
 * @author    Roman Gsponer <support@plain-solutions.net>
 * @link      https://github.com/plain-solutions-gmbh/
 * @copyright Roman Gsponer
 * @license   MIT / 
 */

use Kirby\Toolkit\I18n;
use Kirby\Http\Request\Files;
use Kirby\Filesystem\F;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;

class Request
{


    /**
     * Page with form
     *
     * @var \Kirby\Cms\Page
     */
    protected $page;


    protected $page_id;

    protected $form_id;

    /**
     * Request container
     *
     * @var \Kirby\Cms\Page
     */
    protected $container;

    /**
     * Current Request
     *
     * @var \Kirby\Cms\Page
     */
    protected $request;

    /**
     * Current Request
     *
     * @var \Kirby\Cms\Pages
     */
    protected $forms;

    /**
     * Magic getter function
     *
     * @param Array $props
     * 
     * @return mixed
     */
    public function __construct($props)
    {
        
        $this->page_id = trim($props['page_id'] ?? '', '/') ?: 'site';
        $this->form_id = $props['form_id'] ?? null;

        //Get Page
        if ($this->page_id === 'site') {
            $this->page = site();
        } else {
            $this->page = site()->index(true)->find($this->page_id);
        }

        if ($this->page === null) {
            throw new \Kirby\Exception\NotFoundException("Page '{$this->page_id}' not found");
        }

        $this->forms = $this->page->index(true)->filterBy('intendedTemplate', 'formcontainer');

        //Get container
        if ($props['form_id'] ?? false) {
            
            //Set Container
            $this->container = $this->forms->findBy('slug', $props['form_id']);

        } 

        //Create if not exists
        if (is_null($this->container) && ($props['allowCreate'] ?? false)) {
            $this->createContainer($props);
        }

        //Set current request
        if ($props['request_id'] ?? false) {
            $this->request($props['request_id']);
        }
            
    }

   
    /**
     * Create Formcontainer
     *
     * @param array $props
     * 
     * @return null
     */
    private function createContainer($props) {

        site()->kirby()->impersonate('kirby');

        $this->container = $this->page->childrenAndDrafts()->findBy('slug', $props['form_id']);

        $this->container ??= $this->page->createChild([
            'slug' => $props['form_id'],
            'template' => 'formcontainer',
            'content' => [ 
                'name' => $props['form_name'] ?? $props['form_id'],
            ]
        ]);

    }

    /**
     * Set/Get Request
     *
     * @param string $request_id
     * 
     * @return \Kirby\Cms\Page
     */
    private function request($request_id = null) {

        if (!is_null($request_id) && is_null($this->container) === false) {

            $this->request = $this->container->draft($request_id);
            
        }

        return $this->request;

    }

    /**
     * Create a new request
     *
     * @param array $content
     * @param string $requestid
     * 
     * @return \Kirby\Cms\Page|null
     */
    public function create($content, $requestid): \Kirby\Cms\Page|null
    {


        if (is_null($this->request($requestid))) {

            site()->kirby()->impersonate('kirby');

            $this->request = $this->container->createChild([
                'slug' => $requestid,
                'template' => 'formrequest',
                'content' => $content
            ]);

            return $this->request;
        }

        return null;
        
    }

    /**
     * Update the request as page
     *
     * @param array $input Changes
     * 
     * @return \Kirby\Cms\Page|null
     * 
     */
    public function update(array $input = [])
    {

        if (!is_null($this->request)) {

            site()->kirby()->impersonate('kirby');
            return $this->request = $this->request->update($input);

        }

        return null;
    }

    /**
     * Update the formdata of the request
     *
     * @param array $input Changes
     * 
     * @return \Kirby\Cms\Page|null
     * 
     */
    public function updateFormdata(array $input = [])
    {

        $fd = json_decode($this->request->content()->formdata()->value(), true);
        $fd = array_merge($fd, $input);
        return $this->update(['formdata' => json_encode($fd)]);
        
    }
    

    /**
     * Delete request
     * 
     * @return \Kirby\Cms\Page|null
     * 
     */
    public function delete () {

        if (!is_null($this->request)) {

            site()->kirby()->impersonate('kirby');
            $this->request->delete();

            if($this->container->hasDrafts() === false) {
                $this->container->delete();
            }
            
            return true;
        }

        return false;
    }

    public function deleteAll() {
        $this->container->delete(true);
        return true;
    }

    /**
     * Set storage enabled/disabled for this form
     *
     * @param array $params
     * @return array
     */
    public function setStorageEnabled($params = [])
    {
        if (is_null($this->container) && $this->form_id) {
            $this->createContainer([
                'form_id' => $this->form_id,
                'form_name' => $this->form_id,
            ]);
        }
        if (is_null($this->container)) {
            return ['enabled' => true];
        }
        $enabled = $params['enabled'] ?? true;
        $this->updateContainer([
            'storage_enabled' => $enabled ? 'true' : 'false'
        ]);
        return ['enabled' => $enabled];
    }

    /**
     * Check if storage is enabled for a container
     *
     * @param \Kirby\Cms\Page|null $container
     * @return bool
     */
    public function isStorageEnabled($container = null): bool
    {
        $container ??= $this->container;
        if (is_null($container)) return true;
        return $container->content()->storage_enabled()->value() !== 'false';
    }

    /**
     * Update container
     *
     * @param array $input Changes
     * 
     * @return \Kirby\Cms\Page
     * 
     */

    public function updateContainer(array $input = [])
    {

        site()->kirby()->impersonate('kirby');
        return $this->container = $this->container->update($input);

    }

    
    private function verifyName($form_name) {

        if (is_null($this->container) === false && $this->container->name()->value() !== $form_name) {
            $this->updateContainer([
                'name' => $form_name
            ]);
        }

    }

    /**
     * Get infos of requests
     *
     * @param array $kind Kind of infos
     * @param \Kirby\Cms\Page $container Container to init
     * 
     * @return array|string
     * 
     */
    public function info($params = [])
    {

        if (array_key_exists('form_name', $params)) {
            $this->verifyName($params['form_name']);
        }

        $result = $this->infoPart('array');
        $result['storageEnabled'] = $this->isStorageEnabled();
        return $result;


    }

    public function infoPart($kind = "count", $container = null)
    {

        $container ??= $this->container;
        $counter = [0,0,0];

        if (is_null($container) === false && $container->hasDrafts()) {
            $counter = [
                $container->drafts()->count(),
                $container->drafts()->filterBy('read', '')->count(),
                $container->drafts()->filterBy([['read', ''],['error', '!=', '']])->count()
            ];
        }
    


        switch ($kind) {
            case 'count':
                return $counter[0];
                break;
            
            case 'read':
                return $counter[1];
                break;
            
            case 'fail':
                return $counter[2];
                break;
            
            case 'state':
                if ($this->infoPart('read', $container) > 0)
                    return 'positive';

                if ($this->infoPart('fail', $container) > 0)
                    return 'negative';

                return 'info';
                break;

            case 'theme':
                if ($this->infoPart('read', $container) > 0)
                    return 'positive';

                if ($this->infoPart('fail', $container) > 0)
                    return 'negative';

                return 'gray';
                break;

            case 'text':
                $text = $this->infoPart('read', $container) . "/" . $this->infoPart('count', $container) . " " . I18n::translate('form.block.inbox.new');

                if ($this->infoPart('fail', $container) > 0)
                    $text .= " & " . $this->infoPart('fail', $container) . " " . I18n::translate('form.block.inbox.failed');

                return $text;
                break;
            
            default:
            
                return [
                    "count" => $this->infoPart('count', $container),
                    "read" => $this->infoPart('read', $container),
                    "fail" => $this->infoPart('fail', $container),
                    "state" => $this->infoPart('state', $container),
                    "theme" => $this->infoPart('theme', $container),
                    "text" => $this->infoPart('text', $container)
                ];
        }
                    
        
    }

    private function downloadLink($form_id, $title) {

        $encodedPageId = str_replace('/', '__DS__', $this->page_id);

        return A::join([
            kirby()->url(),
            'form',
            'download',
            csrf(),
            $encodedPageId,
            $form_id,
            Str::slug($title)
        ], '/') . '.csv';
    }

    /**
     * Create a CSV line with proper escaping for delimiters and newlines
     */
    private function csvLine(array $columns): string
    {
        $normalized = array_map(static function ($value) {
            if ($value === null) {
                $value = '';
            } elseif (is_bool($value)) {
                $value = $value ? '1' : '0';
            } elseif (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif (is_object($value)) {
                if (method_exists($value, 'value')) {
                    $value = $value->value();
                } elseif (method_exists($value, '__toString')) {
                    $value = (string) $value;
                } else {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            $string = (string) $value;

            $string = str_replace(["\r\n", "\r"], "\n", $string);

            // Submitted values must not run as formulas in spreadsheet apps.
            // Plain numbers and phone numbers stay untouched.
            if (
                preg_match('/^\s*[=+\-@]|^[\t\n]/', $string) === 1 &&
                preg_match('/^[+\-]?[0-9 .,()\/\-]+$/', $string) !== 1
            ) {
                $string = "'" . $string;
            }

            return $string;
        }, $columns);

        $stream = fopen('php://temp', 'r+');
        // No escape character: quotes are doubled, so a backslash
        // can't break out of a cell
        fputcsv($stream, $normalized, ';', '"', '');
        rewind($stream);
        $line = rtrim(stream_get_contents($stream), "\r\n");
        fclose($stream);

        return $line;
    }

    public function download()
    {

        $output = null;

        $parseField = static function ($field) {
            $array = json_decode($field->value(), true) ?? [];
            unset($array['summary']);
            return $array;
        };

        //Entries can differ in their fields: match the values by field name
        $columns = [];
        $entries = [];

        foreach ($this->container->drafts()->sortBy('received', 'desc') as $b) {

            $content = $b->content();
            $columns += $parseField($content->formfields());
            $entries[] = [
                $b->slug(),
                $parseField($content->formdata()),
                $content->received()->value()
            ];

        }

        foreach ($entries as [$id, $data, $received]) {

            if ($output === null) {
                $header = array_merge(['ID'], array_values($columns), ['Received']);
                // UTF-8 BOM, so spreadsheet apps like Excel detect the encoding
                $output = "\xEF\xBB\xBF" . $this->csvLine($header) . "\n";
            }

            $values = array_map(fn ($key) => $data[$key] ?? '', array_keys($columns));
            $output .= $this->csvLine(array_merge([$id], $values, [$received])) . "\n";

        }

        return $output;
    }

    /**
     * Get cinfos about request
     *
     * @param array $props Properies to add
     * 
     * @return array|string
     * 
     */
    public function requestsArray($props = []) {
        
        $out = array();
        $filter = $props['filter'] ?? [];

        foreach ($this->forms as $a) {

            $content = [];
            $read = 0;

            if (count($filter) > 0 && in_array($a->slug(), $filter) === false) {
                continue;
            }

            foreach ($a->drafts()->sortBy('received', 'desc') as $b) {
                if ($b->read())
                    $read ++;
                array_push($content, array_merge($b->content()->toArray(), $b->toArray()));
            }

            $pagetitle = ($a->parent()) ? $a->parent()->title()->value() : site()->title()->value();
            $formtitle = $pagetitle . " - " .  $a->name()->value();

            $out[$a->slug()] = [
                "content" => $content,
                "id" => $a->slug(),
                "page" => $this->page_id,
                "uuid" => $a->content()->uuid()->value(),
                "storageEnabled" => $this->isStorageEnabled($a),
                "header" => [
                    "page" => $pagetitle,
                    "name" => $formtitle,
                    "state" => $this->infoPart('array', $a),
                    "download" => $this->downloadLink($a->slug(), $formtitle)
                ]
            ] ;
            
        }

        // Add placeholder entries for filtered forms that have no container yet
        foreach ($filter as $form_id) {
            if (!isset($out[$form_id])) {
                $pagetitle = ($this->page && $this->page->title()) ? $this->page->title()->value() : site()->title()->value();
                $formtitle = $pagetitle . " - " . $form_id;

                // Check if container exists as draft (without being in forms index)
                $existingContainer = $this->page->childrenAndDrafts()->findBy('slug', $form_id);
                $storageEnabled = true;
                if ($existingContainer && $existingContainer->content()->storage_enabled()->value() === 'false') {
                    $storageEnabled = false;
                }

                $out[$form_id] = [
                    "content" => [],
                    "id" => $form_id,
                    "page" => $this->page_id,
                    "uuid" => $existingContainer ? $existingContainer->content()->uuid()->value() : "",
                    "storageEnabled" => $storageEnabled,
                    "header" => [
                        "page" => $pagetitle,
                        "name" => $formtitle,
                        "state" => $this->infoPart('array', $existingContainer),
                        "download" => ""
                    ]
                ];
            }
        }

        return $out;
    }

    /**
     * Download Files in the Form
     * 
     * @return mixed
     */
    public function uploadFiles($fields)
    {
        
        $file_obj = new Files();

        //Become almighty
        kirby()->impersonate('kirby');

        //Prepare array for mail attachment
        $attachments = array();

        //Prepare array for request
        $fileinfos = [];

        //Prepare array for filename colision
        $filenames = array();

        //Increser for filename colision
        $index = 1;

        //Walker through file fields
        foreach ($fields as $field_slug) {

            //Prepare Field
            $filearray = [];

            //Walker through files in fields
            foreach ($file_obj->get($field_slug) as $f) {

                if ($f['error'] > 0) {
                    break;
                }

                $name = F::safeName($f['name']);

                //Check for filename colision
                if ( in_array($name, $filenames ) ){

                    $name = explode('.', $name);
                    $name[0] .= "_" . $index;
                    $name = implode('.', $name);
                    $index ++;
                }

                //Insert name to filename colision
                array_push($filenames, $name);

                $tmpName  = pathinfo($f['tmp_name']);
                
                $filename = $tmpName['dirname']. '/'. $name;

                rename($f['tmp_name'], $filename);

                //Push File for email upload
                array_push($attachments, $filename);

                //Save file to request page (only if storage is enabled)
                if (!is_null($this->request)) {
                    $localfile = $this->request->createFile([
                        'source'     => $filename,
                        'template'   => 'formfile',
                        'filename'   => $name,
                        'content'   => [
                            'filename'   =>  $f['name'],
                            'field'      => $field_slug
                        ]
                    ]);

                    //Push fileinfos
                    array_push($filearray, [
                        'name' => F::safeName($f['name']),
                        'tmp_name' => $name,
                        'location' => $localfile->url(),
                        'size' => $f['size']
                    ]);
                }

            }

            $fileinfos[$field_slug] = $filearray;

            
        }

        if (!is_null($this->request)) {
            $this->update(['attachment' => json_encode($fileinfos)]);
        }

        return $attachments;
        
    }

    /** 
    * API from Panel 
    *
    * @param array $res Responding data
    * 
    * @return mixed
    * 
    */
    public function api($res) {

        $params = json_decode($res['params'] ?? "", true);
        return $this->{$res['action']}($params);
    }

}

?>