export interface ParticipantRule {
  id: number;
  max_group_size: number;
}

export interface ParticipantAccess {
  id: number;
  user_id: number;
  status: string;
  user: { id: number; name: string; email: string };
}

export interface CohortGroupMember {
  program_access_id: number;
  status: string;
  is_leader: boolean;
  user: { id: number; name: string; email: string };
}

export interface CohortGroup {
  id: number;
  name: string;
  leader_program_access_id: number | null;
  member_count: number;
  members: CohortGroupMember[];
}

export interface ParticipantRoster {
  rule: ParticipantRule | null;
  groups: CohortGroup[];
  available_accesses: ParticipantAccess[];
}
