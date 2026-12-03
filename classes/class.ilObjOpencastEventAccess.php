<?php

declare(strict_types=1);

/**
 * Class ilObjOpencastEventAccess
 *
 * @author Farbod Zamani Boroujeni <zamani@elan-ev.de>
 */
class ilObjOpencastEventAccess extends ilObjectPluginAccess
{
    /**
     * Default RBAC permissions granted per role of the enclosing course on creation.
     *
     * @var array<string, list<string>>
     */
    private const DEFAULT_PERMISSIONS = [
        'member' => ['visible', 'read'],
        'tutor' => ['visible', 'read', 'copy'],
        'admin' => ['visible', 'read', 'copy', 'write', 'delete'],
    ];

    /**
     * Checks whether a user may invoke a command or not
     * (this method is called by ilAccessHandler::checkAccess)
     *
     * Please do not check any preconditions handled by
     * ilConditionHandler here. Also don't do usual RBAC checks.
     *
     * @param string $a_cmd command (not permission!)
     * @param string $a_permission permission
     * @param int $a_ref_id reference id
     * @param int $a_obj_id object id
     * @param int|null $a_user_id user id (default is current user)
     * @return bool true, if everything is ok
     */
    public function _checkAccess(string $a_cmd, string $a_permission, int $a_ref_id, int $a_obj_id, ?int $a_user_id = null): bool
    {
        global $DIC;

        if (!$a_user_id) {
            $a_user_id = $DIC->user()->getId();
        }

        $access = $DIC->access();

        switch ($a_permission) {
            case "read":
                if (!self::checkOnline($a_obj_id) &&
                    !$access->checkAccessOfUser($a_user_id, "write", "", $a_ref_id)) {
                    return false;
                }
                break;
            case "write":
                return $access->checkAccessOfUser($a_user_id, "write", "", $a_ref_id);
        }

        return true;
    }

    /**
     * Checks whether the Object is online
     * @param int $a_id
     * @return bool
     */
    public static function checkOnline(int $a_id): bool
    {
        global $DIC;

        $db = $DIC->database();
        $set = $db->queryF(
            'SELECT is_online FROM ' . ilOpencastEventPlugin::TABLE_NAME . ' WHERE id = %s',
            ['integer'],
            [$a_id]
        );

        $rec = $db->fetchAssoc($set);
        return (bool) ($rec["is_online"] ?? false);
    }

    /**
     * Sets default RBAC permissions upon object creation.
     *
     * The permissions are granted to the roles of the course the object is placed in,
     * no matter whether it is created directly in the course or further down, e.g. in a folder.
     *
     * @param int $ref_id ref id
     */
    public static function setDefaultPerms(int $ref_id): void
    {
        global $DIC;
        $course_ref_id = $DIC->repositoryTree()->checkForParentType($ref_id, 'crs');
        if ($course_ref_id === 0) {
            return;
        }
        $course = ilObjectFactory::getInstanceByRefId($course_ref_id, false);
        if (!$course instanceof ilObjCourse) {
            return;
        }

        self::grantPermissions($ref_id, $course->getDefaultMemberRole(), self::DEFAULT_PERMISSIONS['member']);
        self::grantPermissions($ref_id, $course->getDefaultTutorRole(), self::DEFAULT_PERMISSIONS['tutor']);
        self::grantPermissions($ref_id, $course->getDefaultAdminRole(), self::DEFAULT_PERMISSIONS['admin']);
    }

    /**
     * Grants the given named permissions to a role on a reference.
     *
     * @param int $ref_id ref id
     * @param int $role_id role to grant the permissions to
     * @param list<string> $permissions permission operation names
     */
    private static function grantPermissions(int $ref_id, int $role_id, array $permissions): void
    {
        global $DIC;
        $review = $DIC->rbac()->review();
        $ops_ids = array_map(
            static fn(string $name): int => $review->_getOperationIdByName($name),
            $permissions
        );
        $DIC->rbac()->admin()->grantPermission($role_id, $ops_ids, $ref_id);
    }

    /**
     * Checks if the user is anonymous.
     * @return bool
     */
    public static function isAnonymousUser(): bool
    {
        global $DIC;
        return $DIC->user()->getId() === ANONYMOUS_USER_ID;
    }

    /**
     * Checks whether the object could be accessed.
     * @param string $permission
     * @param null|int $ref_id
     * @param null|int $user_id
     * @return bool
     */
    public static function hasPermission(string $permission, ?int $ref_id = null, ?int $user_id = null): bool
    {
        global $DIC;
        $access = $DIC->access();
        $ref_id ??= (int) ($DIC->http()->request()->getQueryParams()['ref_id'] ?? 0);

        if ($user_id === null) {
            return $access->checkAccess($permission, '', $ref_id);
        }
        return $access->checkAccessOfUser($user_id, $permission, '', $ref_id);
    }
}
