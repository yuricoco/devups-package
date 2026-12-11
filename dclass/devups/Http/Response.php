<?php

/**
 * Chaine fluide, terminale, pour construire ET emettre la reponse d'une
 * action de controleur (CRUD admin ou API front) :
 *
 *   \Response::success()
 *       ->set('slide', $slide)
 *       ->append(compact('tablerow'))
 *       ->message(t('Slide created successfully'))
 *       ->response(); // ou ->response(201)
 *
 * response() (JSON) et render() (vue Blade) font directement tout ce
 * qu'il y a a faire ensuite - code HTTP, en-tetes, sortie, arret - a la
 * place de Genesis::json_encode()/Genesis::renderView()+die : le
 * debogage de "ce qui se passe apres le retour du controleur" se fait
 * desormais ICI, au plus pres de l'ecriture du controleur, plutot que
 * dans Router.php/Genesis.php.
 *
 * ETAPE 7.x (v8.0) : voir TODO.md "Response - API fluide terminale".
 * `return $data;` brut (tableau construit a la main) reste une voie
 * legacy valide - le pipeline existant (Genesis::json_encode() derriere
 * Request::Controller()) continue de fonctionner pour tout code qui ne
 * passe pas par Response. Response est le chemin RECOMMANDE pour tout
 * code neuf ou touche, pas une obligation retroactive sur le reste du
 * framework.
 */
class Response
{
    /** @var array<string, mixed> */
    private array $data;

    /** @param array<string, mixed> $data */
    private function __construct(array $data)
    {
        $this->data = $data;
    }

    public static function success(): self
    {
        return new self(['success' => true]);
    }

    public static function fail($detail = null): self
    {
        $data = ['success' => false];
        if ($detail !== null) {
            $data['detail'] = $detail;
        }
        return new self($data);
    }

    public function set($key, $value): self
    {
        $this->data[$key] = $value;
        return $this;
    }

    /**
     * Fusionne un tableau associatif (ex. compact(...)) - les cles deja
     * posees (set()/error()/message()/...) restent prioritaires en cas
     * de conflit.
     */
    /** @param array<string, mixed> $data */
    public function append(array $data): self
    {
        $this->data = $this->data + $data;
        return $this;
    }

    /**
     * Erreur de validation liee a un champ precis - toujours une map
     * champ => message (jamais une simple chaine, voir dform.js:
     * binderror() qui l'attend ainsi).
     */
    public function error($field, $message): self
    {
        $this->data['success'] = false;
        $this->data['error'][$field] = $message;
        return $this;
    }

    /**
     * Message generique, non lie a un champ (ex. toast de succes/echec).
     */
    public function message($detail): self
    {
        $this->data['detail'] = $detail;
        return $this;
    }

    public function redirect($url): self
    {
        $this->data['redirect'] = $url;
        return $this;
    }

    public function reload(): self
    {
        $this->data['reload'] = true;
        return $this;
    }

    /**
     * @internal expose pour les tests - ne declenche aucune sortie.
     */
    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Emet la reponse JSON et arrete l'execution. $code remplace le 200
     * par defaut (404, 422, 500...).
     */
    public function response(int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json');

        global $_start;
        if (isset($_start)) {
            header('X-Exec-Time: ' . (microtime(true) - $_start));
        }

        echo json_encode($this->data, JSON_INVALID_UTF8_IGNORE);
        die;
    }

    /**
     * Rend une vue Blade et arrete l'execution, avec les donnees
     * accumulees dans la chaine comme variables de vue.
     */
    public function render(string $view, int $code = 200): never
    {
        http_response_code($code);
        \Genesis::renderView($view, $this->data);
        die;
    }
}
