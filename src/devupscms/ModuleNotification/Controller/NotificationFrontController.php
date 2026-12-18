<?php

namespace devupscms\ModuleNotification\Controller;

#[\Api(name: '/notification')]
class NotificationFrontController extends \dclass\devups\Controller\FrontController
{

    /** Notifications du compte connecte. */
    #[\Auth(authorized: 1)]
    #[\GET]
    public function index()
    {
        $qb = \Notification::initQb()->where('this.user_id', '=', (int)\Auth::$user_id)->with('notificationtype', ['_key']);

        return $qb->lazyloading(function (\dclass\devups\Datatable\Lazyloading $ll) {
            $ll->append('nbunread', \Notification::where("user_id", \Auth::$user_id)
                ->where("status", "<", 1)
                ->count());
        });
    }

    /**
     * @return array
     */
    #[\Auth(authorized: 1)]
    #[\PUT(path: '/notified')]
    public function notified()
    {

        //        $ids = Request::post("ids");
        return \Notification::where("user_id", \Auth::$user_id)
            ->where('this.status', "=", -1)
            //        where("this.id")
            //            ->in($ids)
            ->update([
                "status" => '0',
                "viewedat" => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * @return array
     */
    #[\Auth(authorized: 1)]
    #[\PUT(path: '/readall')]
    public function readall()
    {
        \Notification::where("user_id", \Auth::$user_id)
            ->where('this.status', "<", 1)
            ->update([
                "status" => 1,
                "viewedat" => date('Y-m-d H:i:s'),
            ]);
        return ["success" => true];
    }

    /**
     * Marque sa propre notification comme lue. Seul `status` est accepte : le
     * contenu, le lien et le destinataire sont poses par le serveur.
     *
     * @return array
     */
    #[\Auth(authorized: 1)]
    #[\PUT(path: '/:id')]
    public function update($id)
    {
        $notification = \Notification::where('this.user_id', '=', (int)\Auth::$user_id)
            ->where('this.id', '=', (int)$id)->firstOrNull();
        if (!$notification) {
            http_response_code(403);
            return ['success' => false, 'detail' => "Vous n'etes pas autorise a acceder a cette ressource"];
        }
        $status = \Request::raw()['notification']['status'] ?? null;
        if (!is_numeric($status))
            return ['success' => false, 'error' => ['status' => t('invalid value') . ' : status']];

        // une valeur identique n'est pas une erreur
        if ((int)$status !== (int)$notification->status)
            \Notification::where('this.id', '=', (int)$id)->update(['this.status' => (int)$status]);
        return ['success' => true, 'notification' => \Notification::find((int)$id)];
    }

    #[\GET(path: '/alert')]
    public function alert()
    {

        $notifications = \Notification::where("user_id", \Auth::$user_id)
            ->where("status", -1)
            ->orderBy('this.created_at', 'desc')
            ->get();
        $unreaded = \Notification::where("user_id", \Auth::$user_id)
            ->where("status", "=", 0)
            ->count();

        /*if (count($notifications))
            Notification::where("user_id", Auth::$user_id)
                //->where("ping", 1)
                ->update([
                    "ping" => 0
                ]);*/

        return array(
            'success' => true,
            'notifications' => $notifications,
            'unreaded' => $unreaded,
            'detail' => ''
        );
    }
}

// ETAPE 5.2 (v8.0) : alias de compatibilite - voir TODO.md "LOT 5.2".
class_alias(NotificationFrontController::class, 'NotificationFrontController');
