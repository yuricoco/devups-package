<?php

/**
 * Entites d'essai de OwnershipTest, QueryBuilderWriteTest et ResponseMapperTest :
 * un projet appartient a un compte ; tache et materiel lui sont rattaches, donc
 * proprietaire a une relation de distance. Tables : trait UsesOwnedEntities.
 */

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'testproject')]
class Testproject extends \Model implements \JsonSerializable
{
    public $dvguarded = ['status', 'user'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected $id;

    #[ORM\Column(name: 'field', type: 'string', length: 150)]
    protected $field;

    #[ORM\Column(name: 'region', type: 'string', length: 150, nullable: true)]
    protected $region;

    /** meme nom que `user.status` : colonne ambigue si elle n'est pas prefixee */
    #[ORM\Column(name: 'status', type: 'string', length: 30, nullable: true)]
    protected $status;

    #[ORM\ManyToOne(targetEntity: '\User')]
    #[ORM\JoinColumn(nullable: false)]
    public $user;

    public function __construct($id = null)
    {
        $this->id = $id;
        $this->user = new \User();
    }

    public function getId()
    {
        return $this->id;
    }

    public function getRegion()
    {
        return $this->region;
    }
}

#[ORM\Entity]
#[ORM\Table(name: 'testplace')]
class Testplace extends \Model implements \JsonSerializable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected $id;

    #[ORM\Column(name: 'name', type: 'string', length: 150)]
    protected $name;

    public function __construct($id = null)
    {
        $this->id = $id;
    }

    public function getId()
    {
        return $this->id;
    }
}

#[ORM\Entity]
#[ORM\Table(name: 'testtask')]
class Testtask extends \Model implements \JsonSerializable
{
    public $dvguarded = ['category'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected $id;

    #[ORM\Column(name: 'name', type: 'string', length: 150, nullable: true)]
    protected $name;

    #[ORM\Column(name: 'category', type: 'string', length: 1, nullable: true)]
    protected $category;

    #[ORM\ManyToOne(targetEntity: '\Testproject')]
    #[ORM\JoinColumn(nullable: false)]
    public $testproject;

    public function __construct($id = null)
    {
        $this->id = $id;
        $this->testproject = new \Testproject();
    }

    public function getId()
    {
        return $this->id;
    }

    public function getCategory()
    {
        return $this->category;
    }
}

#[ORM\Entity]
#[ORM\Table(name: 'testasset')]
class Testasset extends \Model implements \JsonSerializable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected $id;

    #[ORM\Column(name: 'name', type: 'string', length: 150)]
    protected $name;

    #[ORM\Column(name: 'code', type: 'string', length: 30, nullable: true)]
    protected $code;

    #[ORM\Column(name: 'capex', type: 'float', nullable: true)]
    protected $capex;

    #[ORM\Column(name: 'oil_capacity', type: 'float', nullable: true)]
    protected $oil_capacity;

    #[ORM\Column(name: 'ctms_meter', type: 'boolean')]
    protected $ctms_meter = 0;

    #[ORM\ManyToOne(targetEntity: '\Testproject')]
    #[ORM\JoinColumn(nullable: false)]
    public $testproject;

    #[ORM\ManyToOne(targetEntity: '\Testplace')]
    public $testplace;

    public function __construct($id = null)
    {
        $this->id = $id;
        $this->testproject = new \Testproject();
        $this->testplace = new \Testplace();
    }

    public function getId()
    {
        return $this->id;
    }

    public function getName()
    {
        return $this->name;
    }
}
