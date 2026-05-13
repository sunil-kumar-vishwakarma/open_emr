-- Create program_templates table
CREATE TABLE IF NOT EXISTS `program_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `program_code` varchar(10) NOT NULL,
  `phase` int(11) DEFAULT NULL,
  `template_data` text NOT NULL,
  `created_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `program_phase_unique` (`program_code`, `phase`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert initial data from the PHP array
-- Programs with phases
INSERT INTO `program_templates` (`program_code`, `phase`, `template_data`) VALUES
-- SBP Program (3 phases)
('SBP', 0, 'This client is in the first phase of the three-phase program, which is the evaluative and treatment orientation phase. This client is working on genuine self-disclosure, giving quality testimony, accepting responsibility, and accountability for his behavior.  This client is also working to understand and rehabilitate sex-offending attitudes and belief systems, identifying deviant thoughts and cognitive distortions, as well as learning effective urge and temptation prevention and management skills.'),
('SBP', 1, 'This client is currently in the second phase of the three-phase program, which is the cognitive restructuring phase. Phase II is a structured phase that focuses on the total restructuring of deviant behaviors and thought patterns that will lead to a more pro-social lifestyle and a lower risk of re-offending. The client is working on the acknowledgment of victimization and the development of empathy. He is also working on extinguishing denial and accepting accountability, acknowledging all victims (primary, secondary, and tertiary), developing empathy, and self-assessing offending cycles while interrupting undesirable behavior.'),
('SBP', 2, 'This client is currently in the third phase of the three-phase program which is the relapse prevention preparation phase. This client continues to work on maintaining positive behavioral changes and applying the skills learned. This client is working on restructuring relationships with the community and family, and developing a support system that is aware of problematic behavior and supportive of recovery. This client is working on sex addiction and offending rehabilitation and also working on the establishment of strong boundaries and establishing healthy relationships. This client is working on the development of a detailed and specific Relapse Prevention and Safety Plan.'),

-- AM Program (2 phases)
('AM', 0, 'This client is in the first phase of the two-phase program, which is the evaluative and thought-redirecting phase. This client is working on identifying cues that lead to anger, and developing self-control over thoughts and actions leading to anger and impulsive behavior while learning to manage anger effectively. This client is also working on stabilizing emotions, reducing both the emotional feeling of anger and the corresponding physical reactions.'),
('AM', 1, 'This client is in the second phase of the two phase program, which is the comprehensive emotion regulation phase. This client is also working on stabilizing emotions, reducing both the emotional feeling of anger and the corresponding physical reactions. This client is analyzing how past interactions affect their current thoughts, feelings and behaviors. This client is working on the creation of an anger prevention plan and rate their treatment components for their usefulness and familiarity.'),

-- DV Program (2 phases)
('DV', 0, 'This client is in the first phase of the two phase program, which is the evaluative and accountability acceptance phase. This client is working on self assessing the attitudes and belief systems that are conducive to the justification for abusive and aggressive behavior. This client is working on interrupting, avoiding, and ending violence and abuse within relationships. This client is also working on the development of insight into the need for accountable behavior and immediate interruption of perpetual abusiveness.'),
('DV', 1, 'This client is in the second phase of the two phase program. Which is the emotional self control phase.  This client is learning to identify controlling behaviors, attitudes, and beliefs. This client is also learning about non-threatening, non-violent behaviors and talking and acting in a manner in which their partner feels safe and comfortable expressing themselves and going on about daily living in an undisruptive manner. This client is also learning about honesty and accountability in their intimate relationships and developing behaviors that assist with maintaining honesty and accountability.'),

-- SPCP Program (2 phases)
('SPCP', 0, 'This client is in the first phase of the two phase program, which is the evaluative and improvement assessment phase. This client is working on identifying strengths and weaknesses in social, behavioral, mental health and general life skills affecting parenting family and child caregiving. This client is working on stabilizing emotions and behaviors while creating and maintaining supportive parent-child relationships.'),
('SPCP', 1, 'This client is in the second phase of the two-phase program, which is the improved parenting lifestyle phase. This client is working on providing a stable, supportive home environment, maintaining healthy parental functioning and psychological well-being, and protecting children from the ongoing conflict between parents. This is also working on the development of healthy and appropriate teaching and disciplinary techniques within a family and modeling positive behaviors.'),

-- Programs without phases
('ACP', NULL, 'This client was evaluated and admitted to ABS'' 16 week Addiction Counseling Program on January 18, 2022 and is scheduled to attend psychotherapy sessions weekly to address issues pertaining to addiction, beginning Date.'),
('CRCP', NULL, 'This client was evaluated and admitted to ABS'' 12 week Conflict Resolution Counseling Program on February 4, 2020 and is scheduled to attend psychotherapy sessions weekly, beginning Date.'),
('GCP', NULL, 'This client was evaluated and admitted to ABS'' Gambling Counseling Program and is scheduled to attend psychotherapy sessions weekly, beginning Date.'),
('GMH', NULL, 'This client was admitted to ABS'' General Mental Health Counseling Program on February 4, 2020. The client is scheduled to participate in weekly psychotherapy sessions. The client has demonstrated a willingness to engage in the therapeutic process and is gradually making progress.'),
('DDCP', NULL, 'This client was evaluated and admitted to ABS'' Drinking Driving Counseling Program and is scheduled to attend psychotherapy sessions weekly, beginning Date.'),
('AC', NULL, 'This client was evaluated and admitted to ABS'' Addictions Counseling Program and is scheduled to attend psychotherapy sessions weekly, beginning Date.'); 